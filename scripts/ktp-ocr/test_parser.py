"""Unit tests for Indonesian e-KTP name extraction parser."""

from __future__ import annotations

import unittest

from ktp_parser import extract_ktp_name, restore_name_spacing
from ont_parser import extract_ont_identifiers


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

    def _restore(self, name_text: str, reread: str | None) -> str:
        ocr = [
            _box(40, 80, 360, 105, "NIK : 3275010101900001"),
            _box(40, 120, 110, 145, "Nama"),
            _box(160, 120, 390, 145, name_text),
            _box(40, 165, 150, 190, "Tempat/Tgl Lahir"),
        ]
        nama, _ = extract_ktp_name(ocr)
        self.assertIsNotNone(nama)
        return restore_name_spacing(str(nama), ocr, lambda polygon: reread if polygon[0][0] == 160 else None)

    def test_reread_restores_missing_spaces(self) -> None:
        self.assertEqual(self._restore(":MOH.AHMADFAUZI", ":MOH. AHMAD FAUZI"), "MOH. AHMAD FAUZI")

    def test_reread_never_changes_spelling_or_removes_spaces(self) -> None:
        self.assertEqual(self._restore("MOH.AHMADFAUZI", "MOH. AHMAD FAUZL"), "MOH.AHMADFAUZI")
        self.assertEqual(self._restore("BUDI SANTOSO", "BUDISANTOSO"), "BUDI SANTOSO")
        self.assertEqual(self._restore("BUDI SANTOSO", None), "BUDI SANTOSO")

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

    def test_does_not_merge_tight_ttl_line_even_when_ttl_label_garbled(self) -> None:
        ocr = [
            _box(106, 539, 180, 572, "NIK", 1.0),
            _box(250, 539, 607, 574, ":3173060105700002", 0.996),
            _box(108, 586, 176, 613, "Nama", 1.0),
            _box(294, 588, 389, 612, "DIMYATI", 1.0),
            _box(295, 608, 550, 633, "TEGAL ALUR, 01-05-1970", 0.979),
            _box(111, 608, 281, 634, "Jrm ahir", 0.602),
            _box(110, 632, 249, 656, "Jenis kelamin", 0.987),
            _box(296, 631, 403, 655, "LAKI-LAKI", 0.996),
        ]
        nama, score = extract_ktp_name(ocr)
        self.assertEqual(nama, "DIMYATI")
        self.assertAlmostEqual(score, 1.0)


class OntParserTest(unittest.TestCase):
    def test_extracts_zte_mac_and_gpon_sn(self) -> None:
        ocr = [
            _box(20, 20, 220, 42, "ZTE ZXHN F609"),
            _box(20, 60, 120, 82, "PON SN:"),
            _box(130, 60, 320, 82, "ZTEGC1234567", 0.97),
            _box(20, 100, 110, 122, "MAC:"),
            _box(125, 100, 330, 122, "F8:14:FE:87:6D:0A", 0.95),
        ]
        mac, sn, score = extract_ont_identifiers(ocr)
        self.assertEqual(mac, "F8:14:FE:87:6D:0A")
        self.assertEqual(sn, "ZTEGC1234567")
        self.assertGreaterEqual(score, 0.95)

    def test_extracts_huawei_inline_labels_and_ocr_zero_fix(self) -> None:
        ocr = [
            _box(20, 40, 340, 65, "GPON SN: 485754431A2B3C4D", 0.96),
            _box(20, 80, 340, 105, "WLAN MAC: A4-B1-C2-D3-E4-FO", 0.92),
        ]
        mac, sn, _ = extract_ont_identifiers(ocr)
        self.assertEqual(mac, "A4:B1:C2:D3:E4:F0")
        self.assertEqual(sn, "485754431A2B3C4D")

    def test_extracts_vendor_sn_without_label(self) -> None:
        ocr = [
            _box(20, 40, 280, 65, "HWTC99AA11BB", 0.94),
        ]
        mac, sn, _ = extract_ont_identifiers(ocr)
        self.assertIsNone(mac)
        self.assertEqual(sn, "HWTC99AA11BB")

    def test_extracts_inline_colon_sn_and_mac_with_numpy_boxes(self) -> None:
        import numpy as np

        ocr = [
            (np.array([[20, 40], [260, 40], [260, 65], [20, 65]], dtype=np.float32), "SN:ZXIC01717E20", 0.99),
            (np.array([[20, 90], [280, 90], [280, 115], [20, 115]], dtype=np.float32), "MAC:00-13-8F-02-E7-17", 0.98),
        ]
        mac, sn, _ = extract_ont_identifiers(ocr)
        self.assertEqual(mac, "00:13:8F:02:E7:17")
        self.assertEqual(sn, "ZXIC01717E20")


if __name__ == "__main__":
    unittest.main()
