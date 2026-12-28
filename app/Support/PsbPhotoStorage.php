<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PsbPhotoStorage
{
    public static function store(UploadedFile $file, string $storageDir): string
    {
        $realPath = $file->getRealPath();

        if ($realPath !== false && function_exists('imagecreatefromstring')) {
            $imageInfo = @getimagesize($realPath);
            $width = is_array($imageInfo) ? (int) ($imageInfo[0] ?? 0) : 0;
            $height = is_array($imageInfo) ? (int) ($imageInfo[1] ?? 0) : 0;

            // Cap GD pixel decode to 4096x4096 to keep uncompressed buffers inside typical PHP-FPM memory limits.
            if ($width > 0 && $height > 0 && $width <= 4096 && $height <= 4096) {
                $rawBytes = @file_get_contents($realPath);
                $image = $rawBytes !== false ? @imagecreatefromstring($rawBytes) : false;

                if ($image !== false) {
                    $maxSide = 2048;
                    if ($width > $maxSide || $height > $maxSide) {
                        $scale = $maxSide / max($width, $height);
                        $newWidth = max(1, (int) round($width * $scale));
                        $newHeight = max(1, (int) round($height * $scale));
                        $resized = imagecreatetruecolor($newWidth, $newHeight);

                        if ($resized !== false) {
                            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                            $image = $resized;
                        }
                    }

                    ob_start();
                    $encoded = @imagejpeg($image, null, 85);
                    $cleanBytes = ob_get_clean();

                    if ($encoded && is_string($cleanBytes) && $cleanBytes !== '') {
                        $filename = $storageDir.'/'.Str::ulid()->toBase32().'.jpg';
                        Storage::disk('local')->put($filename, $cleanBytes);

                        return $filename;
                    }
                }
            }
        }

        return (string) $file->store($storageDir, 'local');
    }
}
