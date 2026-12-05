<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;
use RuntimeException;

class ProfilePhotoOptimizer
{
    /**
     * Normalize already-generated image bytes (e.g. an AI enhancement
     * candidate) through the SAME pipeline as customer uploads — EXIF
     * orientation, max-edge scale-down, JPEG re-encode, sha of the exact
     * stored bytes — so candidates are indistinguishable from ordinary
     * photographs at the storage layer.
     *
     * @return array{path: string, mime_type: string, size_bytes: int, width: int, height: int, sha256: string}
     */
    public function processRawBytesAndStore(string $bytes, string $disk, string $objectKey): array
    {
        $maxEdge = max(320, (int) config('jannayaks.media.optimization.max_edge_px', 1600));
        $jpegQuality = min(95, max(40, (int) config('jannayaks.media.optimization.jpeg_quality', 82)));

        // M-05: validate header-declared dimensions BEFORE the decoder runs.
        // These bytes originate from an external AI client, so this boundary
        // is independent of the upload validation path.
        $header = @getimagesizefromstring($bytes);
        if ($header === false) {
            throw new RuntimeException('The image candidate could not be processed as an image.');
        }
        $this->assertDimensionsWithinLimits((int) $header[0], (int) $header[1]);

        $manager = new ImageManager(new Driver);
        try {
            $image = $manager->read($bytes);
            $image->orient();
            $image->scaleDown(width: $maxEdge, height: $maxEdge);

            $encoded = $image->encode(new JpegEncoder(quality: $jpegQuality));
        } catch (DecoderException $decodeFailure) {
            // Malformed bytes that passed header inspection must surface as a
            // safe processing failure, never as a fatal or an internal detail.
            throw new RuntimeException('The image candidate could not be processed.');
        }
        $finalBytes = (string) $encoded;

        $sha256 = hash('sha256', $finalBytes);

        $finalKey = preg_replace('/\.[^.]+$/', '.jpg', $objectKey) ?: ($objectKey.'.jpg');
        $written = Storage::disk($disk)->put($finalKey, $finalBytes);
        if ($written !== true) {
            throw new RuntimeException('Failed to store the photograph.');
        }

        return [
            'path' => $finalKey,
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($finalBytes),
            'width' => $image->width(),
            'height' => $image->height(),
            'sha256' => $sha256,
        ];
    }

    /**
     * Resize and compress an uploaded photograph; store only the processed JPEG.
     * The original oversized upload is never persisted to the media disk.
     *
     * Config (jannayaks.media.optimization):
     * - max_edge_px: longest side after scale-down (default 1600)
     * - jpeg_quality: JPEG quality 0–100 (default 82)
     *
     * @return array{path: string, mime_type: string, size_bytes: int, width: int, height: int}
     */
    public function processAndStore(UploadedFile $file, string $disk, string $objectKey): array
    {
        $maxEdge = max(320, (int) config('jannayaks.media.optimization.max_edge_px', 1600));
        $jpegQuality = min(95, max(40, (int) config('jannayaks.media.optimization.jpeg_quality', 82)));

        // M-05: GD allocates decode memory from the image's PIXEL dimensions,
        // not its file size — a small compressed file can declare enormous
        // dimensions. Read the header (no decode) and enforce the approved
        // input bounds as defence-in-depth before Intervention Image touches
        // the bytes. The normal upload path has already rejected these via
        // ProfileMediaService::assertValidImageUpload.
        $header = @getimagesize($file->getRealPath());
        if ($header === false) {
            throw new RuntimeException('The uploaded file could not be processed as an image.');
        }
        $this->assertDimensionsWithinLimits((int) $header[0], (int) $header[1]);

        $manager = new ImageManager(new Driver);
        try {
            $image = $manager->read($file->getRealPath());
            $image->orient();
            $image->scaleDown(width: $maxEdge, height: $maxEdge);

            $encoded = $image->encode(new JpegEncoder(quality: $jpegQuality));
        } catch (DecoderException $decodeFailure) {
            // Malformed bytes that passed header inspection surface as a safe
            // processing failure, never as a fatal or an internal detail.
            throw new RuntimeException('The uploaded photograph could not be processed. Please try a different image.');
        }
        $bytes = (string) $encoded;

        // Integrity hash of the EXACT bytes written to storage and later served
        // publicly. Captured here — the single point where the final JPEG exists.
        $sha256 = hash('sha256', $bytes);

        $finalKey = preg_replace('/\.[^.]+$/', '.jpg', $objectKey) ?: ($objectKey.'.jpg');
        $written = Storage::disk($disk)->put($finalKey, $bytes);
        if ($written !== true) {
            throw new RuntimeException('Failed to store the optimized photograph.');
        }

        return [
            'path' => $finalKey,
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($bytes),
            'width' => $image->width(),
            'height' => $image->height(),
            'sha256' => $sha256,
        ];
    }

    /**
     * M-05: single source of truth for the pre-decode input bounds
     * (jannayaks.media.optimization.max_input_edge_px / max_input_pixels).
     */
    private function assertDimensionsWithinLimits(int $width, int $height): void
    {
        $maxEdge = max(1, (int) config('jannayaks.media.optimization.max_input_edge_px', 12000));
        $maxPixels = max(1, (int) config('jannayaks.media.optimization.max_input_pixels', 14000000));

        if ($width > $maxEdge || $height > $maxEdge || ($width * $height) > $maxPixels) {
            throw new RuntimeException('The image exceeds the supported dimensions and cannot be processed.');
        }
    }
}
