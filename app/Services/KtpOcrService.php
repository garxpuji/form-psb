<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class KtpOcrService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.ktp_ocr.enabled', false)
            && $this->endpointUrl() !== '';
    }

    /**
     * Extract only the customer's full name from an uploaded KTP photo using the local RapidOCR service.
     *
     * @return array{ok: bool, nama: ?string, confidence: float, message: string}
     */
    public function extractName(UploadedFile $photo): array
    {
        if (! $this->isEnabled()) {
            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Layanan scan KTP belum diaktifkan. Silakan ketik nama pelanggan secara manual.',
            ];
        }

        $realPath = $photo->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_readable($realPath)) {
            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'File foto KTP tidak dapat dibaca. Silakan pilih ulang foto atau ketik manual.',
            ];
        }

        $rawBytes = @file_get_contents($realPath);
        if (! is_string($rawBytes) || $rawBytes === '') {
            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'File foto KTP kosong. Silakan pilih ulang foto atau ketik manual.',
            ];
        }

        $mimeType = $photo->getMimeType() ?: 'image/jpeg';
        $timeout = max(3, (int) config('services.ktp_ocr.timeout', 15));

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withBody($rawBytes, $mimeType)
                ->post($this->endpointUrl().'/scan-ktp');
        } catch (ConnectionException) {
            Log::warning('KTP OCR local service unreachable.');

            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Layanan scan KTP lokal sedang tidak aktif. Silakan ketik nama pelanggan secara manual.',
            ];
        } catch (Throwable $e) {
            Log::warning('KTP OCR request failed.', [
                'exception' => $e::class,
            ]);

            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Gagal memindai foto KTP. Silakan ketik nama pelanggan secara manual.',
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Foto KTP belum bisa dipindai. Pastikan foto terang dan tidak buram, atau ketik manual.',
            ];
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Respon scan KTP tidak valid. Silakan ketik nama pelanggan secara manual.',
            ];
        }

        $sanitizedName = self::sanitizeExtractedName((string) ($payload['nama'] ?? ''));
        $confidence = (float) ($payload['confidence'] ?? 0.0);

        if (($payload['ok'] ?? false) !== true || $sanitizedName === null) {
            return [
                'ok' => false,
                'nama' => null,
                'confidence' => 0.0,
                'message' => 'Nama tidak terbaca otomatis dari foto KTP. Foto ulang lebih dekat & jelas, atau ketik manual.',
            ];
        }

        return [
            'ok' => true,
            'nama' => $sanitizedName,
            'confidence' => round(max(0.0, min(1.0, $confidence)), 4),
            'message' => 'Nama berhasil dibaca dari KTP.',
        ];
    }

    /**
     * Defense-in-depth sanitization for extracted KTP names.
     */
    public static function sanitizeExtractedName(string $rawName): ?string
    {
        $clean = trim($rawName);
        $clean = (string) preg_replace('/[^A-Za-z\s.\'\-,]/u', ' ', $clean);
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean), " .-,_'");
        $clean = mb_strtoupper($clean, 'UTF-8');

        $lettersOnly = (string) preg_replace('/[^A-Z]/', '', $clean);
        if (strlen($lettersOnly) < 2 || mb_strlen($clean, 'UTF-8') > 100) {
            return null;
        }

        return $clean;
    }

    private function endpointUrl(): string
    {
        return rtrim(trim((string) config('services.ktp_ocr.url', 'http://127.0.0.1:8765')), '/');
    }
}
