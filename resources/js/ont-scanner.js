import {
    BarcodeFormat,
    BinaryBitmap,
    BitArray,
    DecodeHintType,
    GlobalHistogramBinarizer,
    HTMLCanvasElementLuminanceSource,
    HybridBinarizer,
    MultiFormatOneDReader,
    MultiFormatReader,
} from '@zxing/library';

const PREFERRED_NATIVE_FORMATS = [
    'code_128',
    'code_39',
    'code_93',
    'itf',
    'codabar',
    'qr_code',
    'data_matrix',
    'aztec',
    'pdf417',
    'ean_13',
    'upc_a',
];

const ONE_D_FORMATS = [
    BarcodeFormat.CODE_128,
    BarcodeFormat.CODE_39,
    BarcodeFormat.CODE_93,
    BarcodeFormat.ITF,
    BarcodeFormat.CODABAR,
    BarcodeFormat.EAN_13,
    BarcodeFormat.UPC_A,
];

const TWO_D_FORMATS = [
    BarcodeFormat.QR_CODE,
    BarcodeFormat.DATA_MATRIX,
    BarcodeFormat.AZTEC,
    BarcodeFormat.PDF_417,
];

const LABELED_MAC_RE =
    /(?:^|[\s;,|&{"'])(?:(?:WAN|LAN|WLAN|WIFI|CM|ETH|ONT|ONU|HOST|DEV(?:ICE)?)[\s\-_]*)?MAC(?:\s*(?:ADDR(?:ESS)?|ID))?[\s:=#"'\-]+([0-9A-Fa-f]{2}(?:[:\-.]?[0-9A-Fa-f]{2}){5})(?=$|[\s;,|&}"'])/i;

const LABELED_SN_RE =
    /(?:^|[\s;,|&{"'])(?:(?:GPON|EPON|XPON|PON|ONT|ONU|DEV(?:ICE)?)[\s\-_]*)?(?:S\/N|SN|SERIAL(?:\s*(?:NO\.?|NUM(?:BER)?))?)[\s:=#"'\-]+([A-Za-z0-9][A-Za-z0-9\-_]{3,63})(?=$|[\s;,|&}"'])/i;

const SEPARATED_MAC_RE = /^([0-9A-Fa-f]{2}[:\-]){5}[0-9A-Fa-f]{2}$/;
const CISCO_MAC_RE = /^[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4}\.[0-9A-Fa-f]{4}$/;
const PURE_HEX_12_RE = /^[0-9A-Fa-f]{12}$/;
const VALID_SN_RE = /^[A-Z0-9][A-Z0-9\-_]{3,63}$/;

let cachedOneDReader = null;
let cachedOneDHints = null;
let cachedTwoDReader = null;
let cachedNativeDetectorPromise = null;

function getOneDReader() {
    if (cachedOneDReader && cachedOneDHints) {
        return { reader: cachedOneDReader, hints: cachedOneDHints };
    }

    const hints = new Map();
    hints.set(DecodeHintType.POSSIBLE_FORMATS, ONE_D_FORMATS);
    hints.set(DecodeHintType.TRY_HARDER, true);

    cachedOneDHints = hints;
    cachedOneDReader = new MultiFormatOneDReader(hints);
    return { reader: cachedOneDReader, hints: cachedOneDHints };
}

function getTwoDReader() {
    if (cachedTwoDReader) {
        return cachedTwoDReader;
    }

    const hints = new Map();
    hints.set(DecodeHintType.POSSIBLE_FORMATS, TWO_D_FORMATS);
    hints.set(DecodeHintType.TRY_HARDER, true);

    const reader = new MultiFormatReader();
    reader.setHints(hints);
    cachedTwoDReader = reader;
    return reader;
}

async function getNativeBarcodeDetector() {
    if (typeof window === 'undefined' || !('BarcodeDetector' in window)) {
        return null;
    }

    if (!cachedNativeDetectorPromise) {
        cachedNativeDetectorPromise = (async () => {
            try {
                const Detector = window.BarcodeDetector;
                if (typeof Detector.getSupportedFormats === 'function') {
                    const supported = await Detector.getSupportedFormats();
                    const usable = PREFERRED_NATIVE_FORMATS.filter((fmt) => supported.includes(fmt));
                    if (usable.length === 0) {
                        return null;
                    }
                    return new Detector({ formats: usable });
                }
                return new Detector({ formats: PREFERRED_NATIVE_FORMATS });
            } catch {
                return null;
            }
        })();
    }

    return cachedNativeDetectorPromise;
}

export function formatMacAddress(raw) {
    const hex = String(raw || '').replace(/[^0-9A-Fa-f]/g, '').toUpperCase();
    if (hex.length !== 12) {
        return null;
    }
    return hex.match(/.{1,2}/g).join(':');
}

function normalizeSnCandidate(raw) {
    const cleaned = String(raw || '')
        .trim()
        .replace(/^(?:(?:GPON|EPON|XPON|PON|ONT|ONU)[\s\-_]*)?(?:S\/N|SN|SERIAL(?:\s*(?:NO\.?|NUM(?:BER)?))?)[\s:=#-]+/i, '')
        .replace(/\s+/g, '')
        .toUpperCase();

    if (!cleaned || cleaned.includes(':') || !VALID_SN_RE.test(cleaned)) {
        return null;
    }

    return cleaned;
}

function truncateDisplay(raw) {
    const clean = String(raw || '').replace(/\s+/g, ' ').trim();
    return clean.length > 28 ? `${clean.slice(0, 28)}...` : clean;
}

/**
 * Parse a single raw barcode/QR text into a normalized MAC or SN matching mode ('mac' | 'sn' | 'auto').
 */
export function parseOntScanPayload(rawText, mode = 'auto') {
    const normalizedText = String(rawText || '')
        .replace(/\0/g, '')
        .replace(/\r\n?/g, '\n')
        .trim();

    if (!normalizedText) {
        return { ok: false, mismatch: false, raw: '', mac: null, sn: null, message: '' };
    }

    const macLabelMatch = normalizedText.match(LABELED_MAC_RE);
    const snLabelMatch = normalizedText.match(LABELED_SN_RE);
    const labeledMac = macLabelMatch ? formatMacAddress(macLabelMatch[1]) : null;
    const labeledSn = snLabelMatch ? normalizeSnCandidate(snLabelMatch[1]) : null;

    const compactSingle = normalizedText.replace(/\s+/g, '');
    const strippedMacPrefix = compactSingle.replace(
        /^(?:(?:WAN|LAN|WLAN|WIFI|CM|ETH|ONT|ONU)[\-_]*)?MAC(?:ADDR(?:ESS)?|ID)?[:=\-_#]+/i,
        ''
    );

    const isExplicitMacShape =
        SEPARATED_MAC_RE.test(strippedMacPrefix) || CISCO_MAC_RE.test(strippedMacPrefix);
    const isPureHex12 = PURE_HEX_12_RE.test(strippedMacPrefix);
    const singleMac = isExplicitMacShape || isPureHex12 ? formatMacAddress(strippedMacPrefix) : null;

    const embeddedMacMatch = normalizedText.match(/\b([0-9A-Fa-f]{2}(?:[:\-][0-9A-Fa-f]{2}){5})\b/);
    const detectedMac = labeledMac || singleMac || (embeddedMacMatch ? formatMacAddress(embeddedMacMatch[1]) : null);

    let detectedSn = labeledSn;
    if (!detectedSn && !labeledMac && !isExplicitMacShape && !/^MAC[:=\-_#]/i.test(compactSingle) && !/\s/.test(normalizedText)) {
        const candidateSn = normalizeSnCandidate(normalizedText);
        if (candidateSn && !PURE_HEX_12_RE.test(candidateSn)) {
            detectedSn = candidateSn;
        }
    }

    if (mode === 'mac') {
        if (detectedMac) {
            return {
                ok: true,
                type: 'mac',
                value: detectedMac,
                mac: detectedMac,
                sn: detectedSn,
                raw: normalizedText,
                warning: '',
            };
        }

        return {
            ok: false,
            mismatch: true,
            raw: normalizedText,
            mac: null,
            sn: detectedSn,
            message: `Terbaca "${truncateDisplay(normalizedText)}" (bukan MAC 12 hex). Arahkan kamera ke barcode MAC Address.`,
        };
    }

    if (mode === 'sn') {
        if (labeledSn) {
            return {
                ok: true,
                type: 'sn',
                value: labeledSn,
                mac: detectedMac,
                sn: labeledSn,
                raw: normalizedText,
                warning: '',
            };
        }

        if (labeledMac || isExplicitMacShape || /^MAC[:=\-_#]/i.test(compactSingle)) {
            return {
                ok: false,
                mismatch: true,
                raw: normalizedText,
                mac: detectedMac,
                sn: null,
                message: `Terbaca MAC Address ("${truncateDisplay(normalizedText)}"). ODP upgrade wajib scan barcode SN ONT.`,
            };
        }

        if (!/\s/.test(normalizedText)) {
            const sn = normalizeSnCandidate(normalizedText);
            if (sn) {
                const isAmbiguousHex12 = PURE_HEX_12_RE.test(sn);
                const warning = isAmbiguousHex12
                    ? `Terisi "${sn}" — pastikan yang dipindai adalah barcode SN ONT, bukan MAC Address.`
                    : '';
                return {
                    ok: true,
                    type: 'sn',
                    value: sn,
                    mac: isAmbiguousHex12 ? formatMacAddress(sn) : null,
                    sn,
                    raw: normalizedText,
                    warning,
                };
            }
        }

        return {
            ok: false,
            mismatch: true,
            raw: normalizedText,
            mac: detectedMac,
            sn: null,
            message: `Format "${truncateDisplay(normalizedText)}" bukan SN ONT. Arahkan kamera ke barcode Serial Number (SN).`,
        };
    }

    // Mode 'auto' (ODP not yet selected)
    if (labeledSn && !labeledMac) {
        return { ok: true, type: 'sn', value: labeledSn, mac: null, sn: labeledSn, raw: normalizedText, warning: '' };
    }
    if (labeledMac && !labeledSn) {
        return { ok: true, type: 'mac', value: labeledMac, mac: labeledMac, sn: null, raw: normalizedText, warning: '' };
    }
    if (labeledSn && labeledMac) {
        return { ok: true, type: 'sn', value: labeledSn, mac: labeledMac, sn: labeledSn, raw: normalizedText, warning: '' };
    }
    if (singleMac) {
        return { ok: true, type: 'mac', value: singleMac, mac: singleMac, sn: null, raw: normalizedText, warning: '' };
    }

    const autoSn = normalizeSnCandidate(normalizedText);
    if (autoSn && !/\s/.test(normalizedText)) {
        return { ok: true, type: 'sn', value: autoSn, mac: null, sn: autoSn, raw: normalizedText, warning: '' };
    }

    return {
        ok: false,
        mismatch: true,
        raw: normalizedText,
        mac: null,
        sn: null,
        message: `Barcode "${truncateDisplay(normalizedText)}" tidak dikenali sebagai MAC atau SN ONT.`,
    };
}

/**
 * Evaluate multiple barcodes found on the same ONT sticker (e.g. stacked SN + MAC + D-SN)
 * and return both the requested target identifier and any companion MAC/SN discovered.
 */
export function resolveOntCandidates(rawTexts, mode = 'auto') {
    let foundMac = null;
    let foundSn = null;
    let fallbackHexSn = null;
    let firstMismatch = null;

    for (const raw of rawTexts) {
        const asMac = parseOntScanPayload(raw, 'mac');
        if (asMac.ok && !foundMac) {
            foundMac = asMac.value;
        }
        if (asMac.sn && !foundSn) {
            foundSn = asMac.sn;
        }

        const asSn = parseOntScanPayload(raw, 'sn');
        if (asSn.ok) {
            if (asSn.warning && !fallbackHexSn) {
                fallbackHexSn = asSn;
            } else if (!asSn.warning && !foundSn) {
                foundSn = asSn.value;
            }
        }
        if (asSn.mac && !foundMac) {
            foundMac = asSn.mac;
        }

        const direct = parseOntScanPayload(raw, mode);
        if (direct.mismatch && !firstMismatch) {
            firstMismatch = direct;
        }
    }

    if (mode === 'mac') {
        if (foundMac) {
            return {
                ok: true,
                type: 'mac',
                value: foundMac,
                mac: foundMac,
                sn: foundSn,
                warning: '',
            };
        }

        if (firstMismatch) {
            return { ...firstMismatch, mac: null, sn: foundSn };
        }
        return null;
    }

    if (mode === 'sn') {
        if (foundSn) {
            return {
                ok: true,
                type: 'sn',
                value: foundSn,
                mac: foundMac,
                sn: foundSn,
                warning: '',
            };
        }
        if (fallbackHexSn) {
            return {
                ...fallbackHexSn,
                mac: foundMac,
                sn: fallbackHexSn.value,
            };
        }
        if (firstMismatch) {
            return { ...firstMismatch, mac: foundMac, sn: null };
        }
        return null;
    }

    // Mode 'auto': if both found on sticker, prefer SN while preserving MAC in cache for ODP switch.
    if (foundSn) {
        return {
            ok: true,
            type: 'sn',
            value: foundSn,
            mac: foundMac,
            sn: foundSn,
            warning: '',
        };
    }
    if (foundMac) {
        return {
            ok: true,
            type: 'mac',
            value: foundMac,
            mac: foundMac,
            sn: null,
            warning: '',
        };
    }
    if (fallbackHexSn) {
        return {
            ...fallbackHexSn,
            mac: foundMac,
            sn: fallbackHexSn.value,
        };
    }

    return firstMismatch;
}

/**
 * Multi-row, multi-window, multi-threshold 1D barcode scanner.
 *
 * Solves two well-known ZXing MultiFormatReader limitations on ONT stickers:
 * 1. ZXing Code128Reader only tests the FIRST start pattern on each row from x=0; text printed
 *    on the left half of ONT stickers (Model, IP, SSID) triggers false starts and prevents
 *    Code128Reader from ever reaching barcodes on the middle/right half. Scanning overlapping
 *    horizontal windows bypasses left/right sticker clutter cleanly.
 * 2. Stacked 1D barcodes (SN + MAC + D-SN) require collecting ALL hits across rows instead of
 *    stopping at the first barcode, and darker thresholds separate blurred narrow white gaps.
 */
export function scanOneDBarcodesFromLuminance(
    lum,
    W,
    H,
    { maxRows = 60, tryReverse = true, stopOnMatch = null } = {}
) {
    const { reader, hints } = getOneDReader();
    const results = [];
    const seen = new Set();

    if (W < 60 || H < 12) {
        return results;
    }

    const yStart = Math.floor(H * 0.06);
    const yEnd = Math.floor(H * 0.94);
    const rowStep = Math.max(4, Math.floor((yEnd - yStart) / Math.max(1, maxRows)));
    const rowAvg = new Uint8ClampedArray(W);

    const xWindows = [
        [0, W],
        [Math.floor(W * 0.25), W],
        [Math.floor(W * 0.38), Math.floor(W * 0.97)],
        [0, Math.floor(W * 0.75)],
    ];

    const ratios = [0.32, 0.44, 0.56];

    for (let y = yStart; y < yEnd; y += rowStep) {
        const yPrev = Math.max(0, y - 1) * W;
        const yCur = y * W;
        const yNext = Math.min(H - 1, y + 1) * W;

        for (let x = 0; x < W; x++) {
            rowAvg[x] = (lum[yPrev + x] + lum[yCur + x] * 2 + lum[yNext + x]) >> 2;
        }

        let rowMatched = false;
        for (const [x0, x1] of xWindows) {
            const winW = x1 - x0;
            if (winW < 60) {
                continue;
            }

            let mn = 255;
            let mx = 0;
            for (let x = x0; x < x1; x++) {
                const v = rowAvg[x];
                if (v < mn) mn = v;
                if (v > mx) mx = v;
            }
            const span = mx - mn;
            if (span < 32) {
                continue;
            }

            const bitRow = new BitArray(winW);

            for (const ratio of ratios) {
                const thr = Math.round(mn + span * ratio);
                bitRow.clear();
                for (let i = 0; i < winW; i++) {
                    if (rowAvg[x0 + i] < thr) {
                        bitRow.set(i);
                    }
                }

                let decoded = null;
                try {
                    const res = reader.decodeRow(0, bitRow, hints);
                    decoded = res?.getText ? String(res.getText()).trim() : null;
                } catch {
                    // Try reversed direction for upside-down stickers.
                    if (tryReverse) {
                        try {
                            bitRow.reverse();
                            const revRes = reader.decodeRow(0, bitRow, hints);
                            decoded = revRes?.getText ? String(revRes.getText()).trim() : null;
                        } catch {
                            decoded = null;
                        }
                    }
                }

                if (decoded) {
                    if (!seen.has(decoded)) {
                        seen.add(decoded);
                        results.push(decoded);
                        if (stopOnMatch && stopOnMatch(results)) {
                            return results;
                        }
                    }
                    rowMatched = true;
                    break;
                }
            }

            if (rowMatched) {
                break;
            }
        }
    }

    return results;
}

function extractLuminanceFromCanvas(canvas) {
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) {
        return null;
    }
    const W = canvas.width;
    const H = canvas.height;
    const data = ctx.getImageData(0, 0, W, H).data;
    const lum = new Uint8ClampedArray(W * H);
    for (let i = 0, j = 0; i < lum.length; i++, j += 4) {
        lum[i] = (data[j] + (data[j + 1] << 1) + data[j + 2]) >> 2;
    }
    return { lum, W, H };
}

function decodeTwoDWithZxing(canvas) {
    const reader = getTwoDReader();
    const luminance = new HTMLCanvasElementLuminanceSource(canvas);

    for (const BinarizerClass of [HybridBinarizer, GlobalHistogramBinarizer]) {
        try {
            const bitmap = new BinaryBitmap(new BinarizerClass(luminance));
            const result = reader.decodeWithState(bitmap);
            const text = result?.getText ? String(result.getText()).trim() : '';
            if (text) {
                return [text];
            }
        } catch {
            // Try next binarizer.
        } finally {
            reader.reset();
        }
    }

    return [];
}

async function decodeCanvasAllCandidates(canvas, nativeDetector, { mode = 'auto', live = false } = {}) {
    const results = [];
    const addUnique = (val) => {
        const clean = String(val || '').trim();
        if (clean && !results.includes(clean)) {
            results.push(clean);
        }
    };

    // 1. Hardware-accelerated native BarcodeDetector (returns all barcodes in frame on Android Chrome).
    if (nativeDetector) {
        try {
            const detected = await nativeDetector.detect(canvas);
            if (Array.isArray(detected)) {
                for (const item of detected) {
                    addUnique(item?.rawValue);
                }
            }
        } catch {
            // Continue to ZXing engines below.
        }
    }

    // If native detector already satisfied the requested mode in live scanning, return immediately.
    if (live && results.length > 0) {
        const quick = resolveOntCandidates(results, mode);
        if (quick?.ok) {
            return results;
        }
    }

    // 2. Multi-row, windowed 1D scanner (collects stacked SN + MAC + D-SN reliably).
    const gray = extractLuminanceFromCanvas(canvas);
    if (gray) {
        const oneDHits = scanOneDBarcodesFromLuminance(gray.lum, gray.W, gray.H, {
            maxRows: live ? 22 : 68,
            tryReverse: !live,
            stopOnMatch: live
                ? (hits) => Boolean(resolveOntCandidates([...results, ...hits], mode)?.ok)
                : null,
        });
        for (const hit of oneDHits) {
            addUnique(hit);
        }
    }

    // 3. 2D QR / DataMatrix / PDF417 fallback if needed (or when collecting full photo bundle).
    const currentMatch = resolveOntCandidates(results, mode);
    if (!currentMatch?.ok || (!live && (!currentMatch.mac || !currentMatch.sn))) {
        for (const hit of decodeTwoDWithZxing(canvas)) {
            addUnique(hit);
        }
    }

    return results;
}

function loadImageElement(file) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        const objectUrl = URL.createObjectURL(file);

        img.onload = () => {
            URL.revokeObjectURL(objectUrl);
            resolve(img);
        };
        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error('Gagal memuat file gambar.'));
        };

        img.src = objectUrl;
    });
}

function drawRotatedCanvas(img, angle, maxDim) {
    const swap = angle === 90 || angle === 270;
    const srcW = img.naturalWidth || img.width;
    const srcH = img.naturalHeight || img.height;
    const scale = Math.min(1, maxDim / Math.max(srcW, srcH));
    const drawW = Math.max(1, Math.round(srcW * scale));
    const drawH = Math.max(1, Math.round(srcH * scale));

    const canvas = document.createElement('canvas');
    canvas.width = swap ? drawH : drawW;
    canvas.height = swap ? drawW : drawH;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    if (!ctx) {
        return null;
    }

    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((angle * Math.PI) / 180);
    ctx.drawImage(img, -drawW / 2, -drawH / 2, drawW, drawH);

    return canvas;
}

/**
 * Decode all MAC/SN barcodes or QR codes from a static image File (photo capture or gallery upload).
 */
export async function decodeOntBarcodeFromFile(file, mode = 'auto') {
    if (!file || !file.type.startsWith('image/')) {
        return null;
    }

    const nativeDetector = await getNativeBarcodeDetector();
    const img = await loadImageElement(file);
    const allRawTexts = [];

    const addUnique = (items) => {
        for (const item of items) {
            if (item && !allRawTexts.includes(item)) {
                allRawTexts.push(item);
            }
        }
    };

    // Try upright first (covers 95% of photos), then 90/270-degree sideways photos only if needed.
    for (const angle of [0, 90, 270]) {
        const canvas = drawRotatedCanvas(img, angle, 2000);
        if (!canvas) {
            continue;
        }

        const hits = await decodeCanvasAllCandidates(canvas, nativeDetector, { mode, live: false });
        addUnique(hits);

        const resolved = resolveOntCandidates(allRawTexts, mode);
        if (resolved?.ok && (mode !== 'auto' || (resolved.mac && resolved.sn))) {
            return resolved;
        }
        // If angle=0 already found valid barcode(s) for auto mode (e.g. sticker with only 1 barcode), avoid rotating unnecessarily.
        if (angle === 0 && resolved?.ok) {
            return resolved;
        }
    }

    return resolveOntCandidates(allRawTexts, mode);
}

/**
 * Live rear-camera barcode/QR scanner controller with continuous autofocus, torch toggle, and clean teardown.
 */
export function createLiveOntScanner({ videoEl, getMode, onDetected, onMismatch, onStatus, onTorchCapability }) {
    let stream = null;
    let videoTrack = null;
    let active = false;
    let timerId = null;
    let tickCount = 0;
    let torchEnabled = false;

    const workCanvas = document.createElement('canvas');
    const workCtx = workCanvas.getContext('2d', { willReadFrequently: true });

    const stop = () => {
        active = false;
        if (timerId !== null) {
            clearTimeout(timerId);
            timerId = null;
        }
        if (videoTrack) {
            try {
                if (torchEnabled) {
                    videoTrack.applyConstraints({ advanced: [{ torch: false }] }).catch(() => {});
                }
            } catch {
                // Ignore torch reset errors during shutdown.
            }
            videoTrack = null;
        }
        torchEnabled = false;
        if (stream) {
            for (const track of stream.getTracks()) {
                try {
                    track.stop();
                } catch {
                    // Ignore already stopped tracks.
                }
            }
            stream = null;
        }
        if (videoEl) {
            videoEl.pause();
            videoEl.srcObject = null;
        }
        onTorchCapability?.(false, false);
    };

    const setTorch = async (enable) => {
        if (!videoTrack) {
            return false;
        }
        try {
            await videoTrack.applyConstraints({ advanced: [{ torch: Boolean(enable) }] });
            torchEnabled = Boolean(enable);
            onTorchCapability?.(true, torchEnabled);
            return torchEnabled;
        } catch {
            return torchEnabled;
        }
    };

    const start = async () => {
        stop();

        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            const secureHint = window.isSecureContext
                ? 'Browser ini tidak mendukung akses kamera langsung.'
                : 'Akses kamera langsung butuh HTTPS. Gunakan tombol "Scan dari Foto" di bawah.';
            throw new Error(secureHint);
        }

        const constraintAttempts = [
            {
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920 },
                    height: { ideal: 1080 },
                },
                audio: false,
            },
            {
                video: { facingMode: 'environment' },
                audio: false,
            },
            {
                video: true,
                audio: false,
            },
        ];

        let lastErr = null;
        for (const constraints of constraintAttempts) {
            try {
                stream = await navigator.mediaDevices.getUserMedia(constraints);
                break;
            } catch (err) {
                lastErr = err;
            }
        }

        if (!stream) {
            const errName = lastErr?.name || '';
            if (errName === 'NotAllowedError' || errName === 'PermissionDeniedError') {
                throw new Error('Izin kamera ditolak browser. Izinkan akses kamera atau gunakan "Scan dari Foto".');
            }
            if (errName === 'NotFoundError' || errName === 'DevicesNotFoundError') {
                throw new Error('Kamera tidak ditemukan di perangkat ini. Gunakan "Scan dari Foto".');
            }
            throw new Error('Gagal membuka kamera. Pastikan tidak dipakai aplikasi lain atau gunakan "Scan dari Foto".');
        }

        videoTrack = stream.getVideoTracks()[0] || null;
        if (videoTrack && typeof videoTrack.getCapabilities === 'function') {
            try {
                const caps = videoTrack.getCapabilities();
                if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
                    videoTrack.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
                }
                onTorchCapability?.(Boolean(caps.torch), false);
            } catch {
                onTorchCapability?.(false, false);
            }
        } else {
            onTorchCapability?.(false, false);
        }

        videoEl.srcObject = stream;
        videoEl.setAttribute('playsinline', 'true');
        videoEl.muted = true;
        await videoEl.play();

        const nativeDetector = await getNativeBarcodeDetector();
        active = true;
        tickCount = 0;

        onStatus?.(
            nativeDetector
                ? 'Kamera aktif (mode cepat). Arahkan barcode/QR ONT ke dalam kotak.'
                : 'Kamera aktif. Arahkan barcode/QR ONT ke dalam kotak dengan jarak ±10–15 cm.'
        );

        const scanFrame = async () => {
            if (!active || !videoEl || !workCtx) {
                return;
            }

            if (videoEl.readyState >= 2 && videoEl.videoWidth > 0 && videoEl.videoHeight > 0) {
                tickCount++;
                const vw = videoEl.videoWidth;
                const vh = videoEl.videoHeight;

                const useFullFrame = tickCount % 3 === 0;
                const sx = useFullFrame ? 0 : Math.round(vw * 0.05);
                const sy = useFullFrame ? 0 : Math.round(vh * 0.20);
                const sw = useFullFrame ? vw : Math.round(vw * 0.90);
                const sh = useFullFrame ? vh : Math.round(vh * 0.60);

                const maxW = 1280;
                const scale = Math.min(1, maxW / sw);
                workCanvas.width = Math.max(1, Math.round(sw * scale));
                workCanvas.height = Math.max(1, Math.round(sh * scale));

                workCtx.drawImage(videoEl, sx, sy, sw, sh, 0, 0, workCanvas.width, workCanvas.height);

                const mode = getMode ? getMode() : 'auto';
                const rawTexts = await decodeCanvasAllCandidates(workCanvas, nativeDetector, { mode, live: true });
                if (active && rawTexts.length > 0) {
                    const match = resolveOntCandidates(rawTexts, mode);
                    if (match?.ok) {
                        stop();
                        onDetected?.(match);
                        return;
                    }
                    if (match?.mismatch) {
                        onMismatch?.(match);
                    }
                }
            }

            if (active) {
                timerId = setTimeout(scanFrame, 170);
            }
        };

        timerId = setTimeout(scanFrame, 200);
    };

    return {
        start,
        stop,
        setTorch,
        isTorchEnabled: () => torchEnabled,
    };
}

window.ontScanner = {
    createLiveOntScanner,
    decodeOntBarcodeFromFile,
    parseOntScanPayload,
    resolveOntCandidates,
    scanOneDBarcodesFromLuminance,
    formatMacAddress,
};
