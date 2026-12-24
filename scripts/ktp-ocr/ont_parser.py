"""ONT sticker MAC Address & Serial Number (SN) extractor from RapidOCR bounding-box output."""

from __future__ import annotations

import re
from typing import Any

from ktp_parser import OcrBox, normalize_ocr_boxes

_MAC_LABEL_RE = re.compile(
    r"\b(?:(?:WAN|LAN|WLAN|WIFI|CM|ETH|ONT|ONU|HOST|DEV(?:ICE)?)[\s\-_]*)?MAC(?:\s*(?:ADDR(?:ESS)?|ID))?\b",
    re.IGNORECASE,
)
_SN_LABEL_RE = re.compile(
    r"\b(?:(?:GPON|EPON|XPON|PON|ONT|ONU|DEV(?:ICE)?)[\s\-_]*)?(?:S\s*/\s*N|SN|SERIAL(?:\s*(?:NO\.?|NUM(?:BER)?))?)\b",
    re.IGNORECASE,
)
_SEPARATED_MAC_RE = re.compile(r"\b([0-9A-Fa-fOo]{2}(?:[:\-][0-9A-Fa-fOo]{2}){5})\b")
_COMPACT_MAC_RE = re.compile(r"\b([0-9A-Fa-f]{12})\b")
_VENDOR_SN_RE = re.compile(
    r"\b((?:ZTEG|ZXIC|HWTC|FHTT|ALCL|TPLG|RUIJ|BDCM|CMSZ|HWTG|MONU)[A-Z0-9]{6,16}|(?:48575443|5A544547|46485454)[0-9A-F]{8})\b",
    re.IGNORECASE,
)
_VALID_SN_RE = re.compile(r"^[A-Z0-9][A-Z0-9\-_]{3,63}$")

_SN_FORBIDDEN_WORDS = {
    "MODEL",
    "ROUTER",
    "MODEM",
    "WIFI",
    "WLAN",
    "SSID",
    "PASSWORD",
    "PASS",
    "USER",
    "ADMIN",
    "DEFAULT",
    "LOGIN",
    "HTTP",
    "HTTPS",
    "INPUT",
    "OUTPUT",
    "POWER",
    "CHINA",
    "MADE",
}


def _normalize_mac(raw: str, fix_ocr_zero: bool = False) -> str | None:
    text = raw.strip().upper()
    if fix_ocr_zero:
        text = text.replace("O", "0")
    hex_only = re.sub(r"[^0-9A-F]", "", text)
    if len(hex_only) != 12:
        return None
    return ":".join(hex_only[i : i + 2] for i in range(0, 12, 2))


def _normalize_sn(raw: str) -> str | None:
    text = re.sub(r"^[\s:=#\-|]+", "", raw.strip())
    token = text.split()[0] if text.split() else ""
    if ":" in token:
        return None
    token = re.sub(r"[^A-Za-z0-9\-_]", "", token).upper()
    if not token or token in _SN_FORBIDDEN_WORDS:
        return None
    if not _VALID_SN_RE.match(token):
        return None
    # Real ONT SNs contain at least one digit.
    if not re.search(r"\d", token) or len(token) < 6:
        return None
    return token


def _find_right_neighbors(label: OcrBox, boxes: list[OcrBox]) -> list[OcrBox]:
    neighbors = [
        b
        for b in boxes
        if b is not label
        and b.x_min >= label.x_max - (label.height * 0.6)
        and abs(b.y_center - label.y_center) <= max(label.height, b.height) * 0.9
        and b.text.strip(" :;.-_|") != ""
    ]
    neighbors.sort(key=lambda b: b.x_min)
    return neighbors


def _extract_mac(boxes: list[OcrBox]) -> tuple[str | None, float]:
    # 1. Prefer explicitly labeled MAC boxes.
    mac_labels = [b for b in boxes if _MAC_LABEL_RE.search(b.text)]
    mac_labels.sort(key=lambda b: b.y_center)

    for label in mac_labels:
        remainder = _MAC_LABEL_RE.sub("", label.text, count=1)
        m = _SEPARATED_MAC_RE.search(remainder) or _COMPACT_MAC_RE.search(remainder)
        if m:
            mac = _normalize_mac(m.group(1), fix_ocr_zero=True)
            if mac:
                return mac, round(label.score, 4)

        for neighbor in _find_right_neighbors(label, boxes):
            m = _SEPARATED_MAC_RE.search(neighbor.text) or _COMPACT_MAC_RE.search(neighbor.text)
            if m:
                mac = _normalize_mac(m.group(1), fix_ocr_zero=True)
                if mac:
                    return mac, round(neighbor.score, 4)

    # 2. Fallback: any colon/hyphen-formatted MAC anywhere on the sticker.
    for box in boxes:
        m = _SEPARATED_MAC_RE.search(box.text)
        if m:
            mac = _normalize_mac(m.group(1), fix_ocr_zero=True)
            if mac:
                return mac, round(box.score, 4)

    return None, 0.0


def _extract_sn(boxes: list[OcrBox], detected_mac: str | None) -> tuple[str | None, float]:
    mac_compact = detected_mac.replace(":", "") if detected_mac else None

    # 1. Prefer explicitly labeled SN / PON SN / GPON SN / S/N boxes.
    sn_labels = [b for b in boxes if _SN_LABEL_RE.search(b.text)]
    sn_labels.sort(key=lambda b: (0 if "pon" in b.text.lower() else 1, b.y_center))

    for label in sn_labels:
        remainder = _SN_LABEL_RE.sub("", label.text, count=1)
        sn = _normalize_sn(remainder)
        if sn and sn != mac_compact:
            return sn, round(label.score, 4)

        for neighbor in _find_right_neighbors(label, boxes):
            sn = _normalize_sn(neighbor.text)
            if sn and sn != mac_compact:
                return sn, round(neighbor.score, 4)

    # 2. Fallback: well-known GPON ONT SN vendor prefixes (ZTEG, HWTC, FHTT, ALCL, etc.).
    for box in boxes:
        m = _VENDOR_SN_RE.search(box.text)
        if m:
            sn = m.group(1).upper()
            if sn != mac_compact:
                return sn, round(box.score, 4)

    return None, 0.0


def extract_ont_identifiers(raw_result: list[Any] | None) -> tuple[str | None, str | None, float]:
    """Extract (mac, sn, confidence) from RapidOCR bounding-box output on an ONT label photo."""
    boxes = normalize_ocr_boxes(raw_result)
    if not boxes:
        return None, None, 0.0

    mac, mac_conf = _extract_mac(boxes)
    sn, sn_conf = _extract_sn(boxes, mac)

    conf = max(mac_conf, sn_conf)
    return mac, sn, round(conf, 4)
