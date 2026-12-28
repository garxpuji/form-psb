#!/usr/bin/env python3
"""Local HTTP microservice for Indonesian e-KTP name extraction via RapidOCR.

Binds strictly to localhost (127.0.0.1) by default so customer KTP images never
leave the VM. Exposes:
  GET  /health   -> {"ok": true, "service": "ktp-ocr"}
  POST /scan-ktp -> {"ok": true, "nama": "...", "confidence": 0.96}
"""

from __future__ import annotations

import io
import json
import logging
import os
import threading
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import Any

import numpy as np
from PIL import Image, ImageOps

try:
    from rapidocr import RapidOCR
except ImportError:
    from rapidocr_onnxruntime import RapidOCR  # type: ignore[no-redef]

from ktp_parser import extract_ktp_name, restore_name_spacing
from ont_parser import extract_ont_identifiers

logging.basicConfig(
    level=os.environ.get("KTP_OCR_LOG_LEVEL", "INFO").upper(),
    format="%(asctime)s [%(levelname)s] %(message)s",
)
logger = logging.getLogger("ktp-ocr")

MAX_UPLOAD_BYTES = int(os.environ.get("KTP_OCR_MAX_BYTES", str(10 * 1024 * 1024)))
MAX_IMAGE_DIM = int(os.environ.get("KTP_OCR_MAX_DIM", "1600"))
HOST = os.environ.get("KTP_OCR_HOST", "127.0.0.1")
PORT = int(os.environ.get("KTP_OCR_PORT", "8765"))

_ocr_engine: RapidOCR | None = None
_ocr_lock = threading.Lock()


def get_ocr_engine() -> RapidOCR:
    global _ocr_engine
    if _ocr_engine is None:
        logger.info("Initializing RapidOCR ONNX engine...")
        _ocr_engine = RapidOCR()
        logger.info("RapidOCR ONNX engine ready.")
    return _ocr_engine


def prepare_image(image_bytes: bytes) -> Image.Image:
    img = Image.open(io.BytesIO(image_bytes))
    img = ImageOps.exif_transpose(img)
    if img.mode != "RGB":
        img = img.convert("RGB")

    width, height = img.size
    if max(width, height) > MAX_IMAGE_DIM:
        img.thumbnail((MAX_IMAGE_DIM, MAX_IMAGE_DIM), Image.Resampling.LANCZOS)

    return img


def _coerce_rapidocr_rows(raw: Any) -> list[Any]:
    """Support both rapidocr v2+ (RapidOCROutput) and legacy rapidocr_onnxruntime tuples."""
    if raw is None:
        return []
    if hasattr(raw, "boxes") and hasattr(raw, "txts") and hasattr(raw, "scores"):
        boxes = raw.boxes
        txts = raw.txts
        scores = raw.scores
        if boxes is None or txts is None or scores is None:
            return []
        return list(zip(boxes, txts, scores))
    if isinstance(raw, tuple) and len(raw) >= 1:
        return raw[0] or []
    return list(raw) if isinstance(raw, list) else []


def run_full_ocr(engine: RapidOCR, arr: np.ndarray) -> list[Any]:
    # RapidOCR keeps the flags of the previous call, so a recognition-only call must not leak into this one.
    with _ocr_lock:
        return _coerce_rapidocr_rows(engine(arr, use_det=True, use_cls=True, use_rec=True))


def reread_text_row(engine: RapidOCR, img: Image.Image, polygon: Any) -> str | None:
    """Recognize a single text row again from a tight crop, which keeps word spacing better than a full page."""
    xs = [float(pt[0]) for pt in polygon]
    ys = [float(pt[1]) for pt in polygon]
    pad = (max(ys) - min(ys)) * 0.25
    crop = img.crop((
        int(max(0, min(xs) - pad)),
        int(max(0, min(ys) - pad)),
        int(min(img.width, max(xs) + pad)),
        int(min(img.height, max(ys) + pad)),
    ))
    with _ocr_lock:
        raw = engine(np.array(crop), use_det=False, use_cls=False, use_rec=True)

    if hasattr(raw, "txts"):
        texts = raw.txts or ()
    else:
        texts = [row[0] for row in (raw[0] or [])] if isinstance(raw, tuple) and raw else []
    return str(texts[0]) if len(texts) == 1 else None


def scan_ktp_name_from_bytes(image_bytes: bytes) -> tuple[str | None, float]:
    img = prepare_image(image_bytes)
    engine = get_ocr_engine()

    # Try original orientation first; only try 90/270-degree fallback if sideways KTP wasn't parsed.
    for angle in (0, 270, 90):
        candidate_img = img if angle == 0 else img.rotate(angle, expand=True)
        rows = run_full_ocr(engine, np.array(candidate_img))

        nama, confidence = extract_ktp_name(rows)
        if nama:
            try:
                nama = restore_name_spacing(
                    nama, rows, lambda polygon: reread_text_row(engine, candidate_img, polygon)
                )
            except Exception:  # The first reading is still usable.
                logger.exception("Re-reading the KTP name row failed.")
            return nama, confidence

    return None, 0.0


def scan_ont_from_bytes(image_bytes: bytes) -> tuple[str | None, str | None, float]:
    img = prepare_image(image_bytes)
    engine = get_ocr_engine()

    best_mac: str | None = None
    best_sn: str | None = None
    best_conf = 0.0

    for angle in (0, 270, 90):
        candidate_img = img if angle == 0 else img.rotate(angle, expand=True)
        rows = run_full_ocr(engine, np.array(candidate_img))

        mac, sn, confidence = extract_ont_identifiers(rows)
        if mac and not best_mac:
            best_mac = mac
            best_conf = max(best_conf, confidence)
        if sn and not best_sn:
            best_sn = sn
            best_conf = max(best_conf, confidence)

        if best_mac and best_sn:
            break

    return best_mac, best_sn, round(best_conf, 4)


class KtpOcrHandler(BaseHTTPRequestHandler):
    server_version = "KtpOcrLocal/1.0"

    def log_message(self, format: str, *args: Any) -> None:
        logger.info("%s - %s", self.address_string(), format % args)

    def _send_json(self, status: int, payload: dict[str, Any]) -> None:
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self) -> None:
        if self.path.rstrip("/") == "/health":
            self._send_json(HTTPStatus.OK, {"ok": True, "service": "ktp-ocr"})
            return
        self._send_json(HTTPStatus.NOT_FOUND, {"ok": False, "message": "Not found"})

    def do_POST(self) -> None:
        endpoint = self.path.rstrip("/")
        if endpoint not in ("/scan-ktp", "/scan-ont"):
            self._send_json(HTTPStatus.NOT_FOUND, {"ok": False, "message": "Not found"})
            return

        try:
            content_length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            self._send_json(HTTPStatus.BAD_REQUEST, {"ok": False, "message": "Invalid Content-Length"})
            return

        if content_length <= 0:
            self._send_json(HTTPStatus.BAD_REQUEST, {"ok": False, "message": "Empty image payload"})
            return

        if content_length > MAX_UPLOAD_BYTES:
            self._send_json(
                HTTPStatus.REQUEST_ENTITY_TOO_LARGE,
                {"ok": False, "message": "Image exceeds maximum allowed size"},
            )
            return

        raw_body = self.rfile.read(content_length)

        if endpoint == "/scan-ont":
            try:
                mac, sn, confidence = scan_ont_from_bytes(raw_body)
            except Exception as exc:  # noqa: BLE001
                logger.warning("ONT OCR failed: %s", exc.__class__.__name__)
                self._send_json(
                    HTTPStatus.UNPROCESSABLE_ENTITY,
                    {
                        "ok": False,
                        "mac": None,
                        "sn": None,
                        "confidence": 0.0,
                        "message": "Gagal memproses foto stiker ONT.",
                    },
                )
                return

            if not mac and not sn:
                self._send_json(
                    HTTPStatus.OK,
                    {
                        "ok": False,
                        "mac": None,
                        "sn": None,
                        "confidence": 0.0,
                        "message": "MAC / SN ONT tidak terbaca dari foto stiker.",
                    },
                )
                return

            self._send_json(
                HTTPStatus.OK,
                {
                    "ok": True,
                    "mac": mac,
                    "sn": sn,
                    "confidence": confidence,
                },
            )
            return

        try:
            nama, confidence = scan_ktp_name_from_bytes(raw_body)
        except Exception as exc:  # noqa: BLE001
            logger.warning("KTP OCR failed: %s", exc.__class__.__name__)
            self._send_json(
                HTTPStatus.UNPROCESSABLE_ENTITY,
                {"ok": False, "nama": None, "confidence": 0.0, "message": "Gagal memproses gambar KTP."},
            )
            return

        if not nama:
            self._send_json(
                HTTPStatus.OK,
                {
                    "ok": False,
                    "nama": None,
                    "confidence": 0.0,
                    "message": "Nama tidak terbaca dari foto KTP.",
                },
            )
            return

        self._send_json(
            HTTPStatus.OK,
            {
                "ok": True,
                "nama": nama,
                "confidence": confidence,
            },
        )


def main() -> None:
    # Pre-warm RapidOCR model on boot so first technician request is fast.
    get_ocr_engine()
    server = ThreadingHTTPServer((HOST, PORT), KtpOcrHandler)
    logger.info("KTP OCR service listening on http://%s:%d", HOST, PORT)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
