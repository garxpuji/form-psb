"""Unit tests for Indonesian e-KTP name extraction parser."""

from __future__ import annotations

import unittest

from ktp_parser import extract_ktp_name


def _box(x1: float, y1: float, x2: float, y2: float, text: str, score: float = 0.96):
    return [[[x1, y1], [x2, y1], [x2, y2], [x1, y2]], text, score]


class KtpParserTest(unittest.TestCase):
    def test_extracts_inline_nama(self) -> None:
        ocr = [
            _box(40, 20, 300, 45, "PROVINSI JAWA BARAT"),
            _box(40, 80, 280, 105, "NIK : 3275010101900001"),
            _box(40, 120, 350, 145, "Nama : BUDI SANTOSO", 0.98),
            _box(40, 160, 360, 185, "Tempat/Tgl Lahir : BEKASI, 01-01-1990"),
        ]
        nama, score = extract_ktp_name(ocr)
        self.assertEqual(nama, "BUDI SANTOSO")
        self.assertAlmostEqual(score, 0.98)

    def test_extracts_split_label_and_value_boxes(self) -> None:
        ocr = [
            _box(40, 80, 110, 105, "NIK"),
            _box(160, 80, 360, 105, "3275010101900001"),
            _box(40, 120, 110, 145, "Narna", 0.91),
            _box(160, 121, 390, 146, ": SITI RAHMAWATI", 0.95),
            _box(40, 165, 150, 190, "Tempat/Tgl Lahir"),
        ]
        nama, score = extract_ktp_name(ocr)
        self.assertEqual(nama, "SITI RAHMAWATI")
        self.assertAlmostEqual(score, 0.95)

    def test_extracts_multiline_long_name(self) -> None:
        ocr = [
            _box(40, 120, 110, 145, "Nama"),
            _box(160, 120, 380, 145, ": MUHAMMAD RIZKY", 0.96),
            _box(162, 152, 340, 177, "PRATAMA PUTRA", 0.94),
            _box(40, 195, 155, 220, "Tempat/Tgl Lahir"),
        ]
        nama, _ = extract_ktp_name(ocr)
        self.assertEqual(nama, "MUHAMMAD RIZKY PRATAMA PUTRA")

    def test_fallback_between_nik_and_ttl_when_nama_label_missing(self) -> None:
        ocr = [
            _box(40, 80, 360, 105, "3275010101900001"),
            _box(160, 125, 340, 150, "AGUS SETIAWAN", 0.93),
            _box(40, 170, 220, 195, "Tempat/Tgl Lahir"),
        ]
        nama, _ = extract_ktp_name(ocr)
        self.assertEqual(nama, "AGUS SETIAWAN")

    def test_ignores_agama_and_returns_none_when_no_name(self) -> None:
        ocr = [
            _box(40, 20, 300, 45, "PROVINSI JAWA BARAT"),
            _box(40, 220, 110, 245, "Agama"),
            _box(160, 220, 260, 245, "ISLAM"),
        ]
        nama, score = extract_ktp_name(ocr)
        self.assertIsNone(nama)
        self.assertEqual(score, 0.0)


if __name__ == "__main__":
    unittest.main()
