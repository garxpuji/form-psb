"""Indonesian e-KTP name extractor from RapidOCR bounding-box output."""

from __future__ import annotations

import re
from dataclasses import dataclass
from typing import Any, Callable

# Matches "Nama" with common OCR typos (e.g. "Narna", "Noma", "N4ma") while excluding "Agama".
_NAMA_LABEL_RE = re.compile(r"^[:;.\-\s]*n[a4o][mnr]{1,2}[a4]\b", re.IGNORECASE)
_NIK_LABEL_RE = re.compile(r"^[:;.\-\s]*n[i1l]k\b", re.IGNORECASE)
_NIK_DIGITS_RE = re.compile(r"\b\d{14,16}\b")
_TTL_LABEL_RE = re.compile(r"(tempat|tgl|tanggal|lahir)", re.IGNORECASE)
_BIRTH_DATE_RE = re.compile(r"\d{2}\s*[\-./]\s*\d{2}\s*[\-./]\s*\d{4}")
_GENDER_RE = re.compile(r"\b(laki[\s\-]*laki|perempuan|gol\.?\s*darah)\b", re.IGNORECASE)

_FORBIDDEN_EXACT = {
    "PROVINSI",
    "KABUPATEN",
    "KOTA",
    "NIK",
    "NAMA",
    "TEMPAT",
    "TGL LAHIR",
    "TEMPAT/TGL LAHIR",
    "JENIS KELAMIN",
    "GOL DARAH",
    "ALAMAT",
    "RT/RW",
    "KEL/DESA",
    "KECAMATAN",
    "AGAMA",
    "STATUS PERKAWINAN",
    "PEKERJAAN",
    "KEWARGANEGARAAN",
    "BERLAKU HINGGA",
    "SEUMUR HIDUP",
    "WNI",
    "LAKI-LAKI",
    "PEREMPUAN",
    "ISLAM",
    "KRISTEN",
    "KATOLIK",
    "HINDU",
    "BUDDHA",
    "KONGHUCU",
}

_FORBIDDEN_PREFIXES = (
    "PROVINSI ",
    "KABUPATEN ",
    "KOTA ",
    "TEMPAT/",
    "TEMPAT ",
    "JENIS KELAMIN",
    "GOL. DARAH",
    "GOL DARAH",
    "ALAMAT",
    "RT/RW",
    "KEL/DESA",
    "KECAMATAN",
    "AGAMA",
    "STATUS ",
    "PEKERJAAN",
    "KEWARGANEGARAAN",
    "BERLAKU ",
)


@dataclass(frozen=True)
class OcrBox:
    text: str
    score: float
    x_min: float
    x_max: float
    y_min: float
    y_max: float

    @property
    def y_center(self) -> float:
        return (self.y_min + self.y_max) / 2.0

    @property
    def height(self) -> float:
        return max(1.0, self.y_max - self.y_min)


def normalize_ocr_boxes(raw_result: list[Any] | None) -> list[OcrBox]:
    """Convert RapidOCR result rows [polygon, text, score] into OcrBox objects."""
    if not raw_result:
        return []

    boxes: list[OcrBox] = []
    for item in raw_result:
        if not isinstance(item, (list, tuple)) or len(item) < 3:
            continue
        poly, text, score = item[0], item[1], item[2]
        cleaned_text = str(text or "").strip()
        if not cleaned_text or poly is None or len(poly) == 0:
            continue

        try:
            xs = [float(pt[0]) for pt in poly]
            ys = [float(pt[1]) for pt in poly]
            conf = float(score)
        except (TypeError, ValueError, IndexError):
            continue

        boxes.append(
            OcrBox(
                text=cleaned_text,
                score=conf,
                x_min=min(xs),
                x_max=max(xs),
                y_min=min(ys),
                y_max=max(ys),
            )
        )

    return boxes


def sanitize_ktp_name(raw_name: str) -> str:
    """Clean OCR artifacts from an extracted KTP name and return uppercase string."""
    text = raw_name.strip()
    # Strip any leading label residue like "Nama :" or ": "
    text = re.sub(r"^[:;.\-_\s|]+", "", text)
    text = re.sub(r"^n[a4o][mnr]{1,2}[a4]\s*[:;.\-_]?\s*", "", text, flags=re.IGNORECASE)
    # Keep letters, spaces, dots, apostrophes, hyphens, commas
    text = re.sub(r"[^A-Za-z\s.'\-,]", " ", text)
    text = re.sub(r"\s+", " ", text).strip(" .-,_'")
    return text.upper()


def is_valid_ktp_name(candidate: str) -> bool:
    """Validate that the sanitized string looks like a real person's name on an e-KTP."""
    if not candidate:
        return False

    letters_only = re.sub(r"[^A-Z]", "", candidate)
    if len(letters_only) < 2 or len(candidate) > 100:
        return False

    if candidate in _FORBIDDEN_EXACT:
        return False

    for prefix in _FORBIDDEN_PREFIXES:
        if candidate.startswith(prefix):
            return False

    if _TTL_LABEL_RE.search(candidate) or _NIK_DIGITS_RE.search(candidate):
        return False

    return True


def name_letters(text: str) -> str:
    return re.sub(r"[^A-Z]", "", text.upper())


def restore_name_spacing(name: str, raw_result: list[Any], reread_row: Callable[[Any], str | None]) -> str:
    """Recover spaces that full-page OCR drops by re-reading only the row(s) holding the name.

    The re-read is used only when it has the same letters and more words, so it can never change the spelling.
    """
    key = name_letters(name)
    rows: list[Any] = []
    for row in raw_result:
        letters = name_letters(str(row[1] or ""))
        if len(letters) >= 2 and (letters in key or key in letters):
            reread = reread_row(row[0])
            if reread and name_letters(reread) == letters:
                row = [row[0], reread, row[2]]
        rows.append(row)

    respaced, _ = extract_ktp_name(rows)
    if respaced and name_letters(respaced) == key and len(respaced.split()) > len(name.split()):
        return respaced
    return name


def _strip_separator_only(text: str) -> str:
    return text.strip(" :;.-_|")


def _is_non_name_value_box(box: OcrBox) -> bool:
    """Reject boxes that clearly belong to other KTP fields (TTL date, NIK, gender, labels)."""
    text = box.text
    if _TTL_LABEL_RE.search(text) or _NIK_DIGITS_RE.search(text) or _BIRTH_DATE_RE.search(text):
        return True
    if _GENDER_RE.search(text):
        return True
    return False


def _has_aligned_left_label(candidate: OcrBox, nama_label: OcrBox, boxes: list[OcrBox]) -> bool:
    """Detect whether another KTP field label (e.g. Tempat/Tgl Lahir, even with OCR typos) sits to the left of candidate."""
    left_col_max_x = max(nama_label.x_max, candidate.x_min) + nama_label.height * 0.4
    for other in boxes:
        if other is nama_label or other is candidate:
            continue
        if _strip_separator_only(other.text) == "":
            continue
        # Must sit below the "Nama" label and in the left label column (strictly left of candidate's value).
        if other.y_center <= nama_label.y_center + nama_label.height * 0.45:
            continue
        if other.x_min > nama_label.x_min + nama_label.height * 3.0:
            continue
        if other.x_max > left_col_max_x:
            continue
        # If this left-column label aligns horizontally with the candidate value box (closer to candidate than Nama is),
        # then candidate belongs to that lower field (e.g. Tempat/Tgl Lahir), NOT to Nama.
        dist_to_other = abs(candidate.y_center - other.y_center)
        dist_to_nama = abs(candidate.y_center - nama_label.y_center)
        if dist_to_other <= max(other.height, candidate.height) * 0.55 and dist_to_other < dist_to_nama:
            return True
    return False


def extract_ktp_name(raw_result: list[Any] | None) -> tuple[str | None, float]:
    """Extract only the customer's full name and confidence score from RapidOCR output."""
    boxes = normalize_ocr_boxes(raw_result)
    if not boxes:
        return None, 0.0

    # Strategy 1: Locate the "Nama" label box and read inline or horizontally aligned value(s).
    nama_labels = [
        b for b in boxes
        if _NAMA_LABEL_RE.search(b.text) and "agama" not in b.text.lower()
    ]
    nama_labels.sort(key=lambda b: b.y_center)

    for label in nama_labels:
        # 1a. Inline value inside the same box, e.g. "Nama : BUDI SANTOSO"
        inline_remainder = _NAMA_LABEL_RE.sub("", label.text, count=1)
        if not _BIRTH_DATE_RE.search(inline_remainder):
            inline_clean = sanitize_ktp_name(inline_remainder)
            if is_valid_ktp_name(inline_clean):
                return inline_clean, round(label.score, 4)

        # 1b. Value in separate box(es) strictly on the SAME horizontal line as "Nama".
        # Indonesian e-KTP vertical line spacing is ~0.75-0.85x box height, so tolerance must stay <= 0.50x.
        row_candidates = [
            b for b in boxes
            if b is not label
            and b.x_min >= label.x_max - (label.height * 0.5)
            and abs(b.y_center - label.y_center) <= max(label.height, b.height) * 0.50
            and not _is_non_name_value_box(b)
            and not _has_aligned_left_label(b, label, boxes)
            and _strip_separator_only(b.text) != ""
        ]
        row_candidates.sort(key=lambda b: b.x_min)

        if row_candidates:
            parts = [b.text for b in row_candidates]
            scores = [b.score for b in row_candidates]

            # Check if a genuinely long name wraps to a second line directly below the first name box
            # (with NO field label in the left column aligned with that second line).
            first_val = row_candidates[0]
            below_candidates = [
                b for b in boxes
                if b not in row_candidates
                and b is not label
                and first_val.height * 0.55 <= (b.y_center - first_val.y_center) <= first_val.height * 1.55
                and abs(b.x_min - first_val.x_min) <= first_val.height * 2.5
                and not _is_non_name_value_box(b)
                and not _has_aligned_left_label(b, label, boxes)
                and _strip_separator_only(b.text) != ""
            ]
            below_candidates.sort(key=lambda b: (b.y_center, b.x_min))
            if below_candidates:
                extra = sanitize_ktp_name(below_candidates[0].text)
                if is_valid_ktp_name(extra):
                    parts.append(below_candidates[0].text)
                    scores.append(below_candidates[0].score)

            combined = sanitize_ktp_name(" ".join(parts))
            if is_valid_ktp_name(combined):
                avg_score = sum(scores) / len(scores)
                return combined, round(avg_score, 4)

    # Strategy 2: Fallback using vertical position between NIK and Tempat/Tgl Lahir
    nik_boxes = [
        b for b in boxes
        if _NIK_LABEL_RE.search(b.text) or _NIK_DIGITS_RE.search(b.text)
    ]
    ttl_boxes = [b for b in boxes if _TTL_LABEL_RE.search(b.text) or _BIRTH_DATE_RE.search(b.text)]

    if nik_boxes and ttl_boxes:
        nik_y = max(b.y_center for b in nik_boxes)
        ttl_y = min(b.y_center for b in ttl_boxes)
        if ttl_y > nik_y:
            between = [
                b for b in boxes
                if nik_y < b.y_center < ttl_y
                and not _NAMA_LABEL_RE.search(b.text)
                and not _is_non_name_value_box(b)
            ]
            between.sort(key=lambda b: (b.y_center, b.x_min))
            for candidate_box in between:
                cleaned = sanitize_ktp_name(candidate_box.text)
                if is_valid_ktp_name(cleaned):
                    return cleaned, round(candidate_box.score, 4)

    return None, 0.0
