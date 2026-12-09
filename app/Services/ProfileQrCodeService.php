<?php

namespace App\Services;

use App\Models\Profile;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\ResultInterface;
use InvalidArgumentException;

/**
 * Profile QR codes — a standard, automatic feature of every published
 * Jannayaks profile. The QR encodes ONLY the canonical public /{slug} URL
 * and is rendered in the owner-approved card specimen: black-and-white QR,
 * circular gold-and-navy JN emblem at the centre, clean white ground and
 * the single approved instruction line below.
 */
class ProfileQrCodeService
{
    /** Owner-approved caption baked into every QR card. */
    public const CARD_CAPTION = 'SCAN OR CLICK TO VIEW MY PROFILE';

    /** Navy of the approved profile visual standard (--jk-blue). */
    private const CARD_INK = [33, 77, 104];

    public function __construct(private ProfileUrlService $profileUrls) {}

    /**
     * Raw QR PNG encoding only the current public canonical URL.
     * High error correction (30%) so the centred JN emblem can never break
     * scannability; 600 px so the composed card stays print-quality.
     */
    public function buildForProfile(Profile $profile): ResultInterface
    {
        if (! $this->profileUrls->isPubliclyVisible($profile)) {
            throw new InvalidArgumentException('QR codes are only available for published profiles.');
        }

        $url = $this->profileUrls->canonicalPublicUrl($profile);
        if ($url === null) {
            throw new InvalidArgumentException('This profile does not have a canonical public URL yet.');
        }

        $this->assertPublicCanonicalPayload($url);

        return Builder::create()
            ->writer(new PngWriter)
            ->writerOptions([])
            ->data($url)
            ->encoding(new Encoding('UTF-8'))
            ->errorCorrectionLevel(ErrorCorrectionLevel::High)
            ->size(600)
            ->margin(4)
            ->roundBlockSizeMode(RoundBlockSizeMode::Margin)
            ->validateResult(false)
            ->build();
    }

    /**
     * The approved QR card: QR with the centred JN emblem and the approved
     * instruction line on a clean white ground. This is THE QR image of the
     * platform — the public profile page, downloads and the member profile
     * URL endpoint all serve this same rendering.
     */
    public function cardPngBytes(Profile $profile): string
    {
        $qr = $this->buildForProfile($profile)->getString();

        return $this->composeCard($qr);
    }

    public function pngBytes(Profile $profile): string
    {
        return $this->cardPngBytes($profile);
    }

    public function encodedPayload(Profile $profile): string
    {
        $url = $this->profileUrls->canonicalPublicUrl($profile);
        if ($url === null) {
            throw new InvalidArgumentException('This profile does not have a canonical public URL yet.');
        }

        $this->assertPublicCanonicalPayload($url);

        return $url;
    }

    private function assertPublicCanonicalPayload(string $url): void
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || preg_match('#^/[A-Za-z0-9][A-Za-z0-9.\-]*$#', $path) !== 1) {
            throw new InvalidArgumentException('QR payload must be a public /{slug} profile URL.');
        }

        if (str_starts_with($path, '/p/')) {
            throw new InvalidArgumentException('QR payload must be a public /{slug} profile URL.');
        }

        $lower = strtolower($url);
        foreach (['/admin', '/staff', '/applications/', '/filament', '/livewire', '/preview'] as $forbidden) {
            if (str_contains($lower, $forbidden)) {
                throw new InvalidArgumentException('QR payload must not encode internal or preview URLs.');
            }
        }
    }

    /* -----------------------------------------------------------------
     * Approved card composition (GD, no extra dependency).
     * ----------------------------------------------------------------- */

    private function composeCard(string $qrPng): string
    {
        $qr = @imagecreatefromstring($qrPng);
        if ($qr === false) {
            return $qrPng; // never fail the endpoint over cosmetics
        }

        $qw = imagesx($qr);
        $qh = imagesy($qr);
        $pad = 48;
        $captionGap = 40;
        $captionSize = 30;
        $captionSpace = $captionGap + $captionSize + 18;

        $width = $qw + $pad * 2;
        $height = $qh + $pad * 2 + $captionSpace;

        $card = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($card, 255, 255, 255);
        imagefill($card, 0, 0, $white);
        imagecopy($card, $qr, $pad, $pad, 0, 0, $qw, $qh);

        $emblemSize = (int) round($qw * 0.23);
        $this->overlayEmblem(
            $card,
            $pad + (int) (($qw - $emblemSize) / 2),
            $pad + (int) (($qh - $emblemSize) / 2),
            $emblemSize,
        );

        $this->drawCaption($card, $width, $pad + $qh + $captionGap, $captionSize);

        ob_start();
        imagepng($card);
        $bytes = (string) ob_get_clean();
        imagedestroy($card);
        imagedestroy($qr);

        return $bytes !== '' ? $bytes : $qrPng;
    }

    /**
     * Centre the circular gold-and-navy JN emblem (public/branding
     * favicon-180.png — the approved emblem artwork) on a white circle
     * backing that keeps clear space around it. Emblem area stays far
     * below the 30% correction budget of the High error-correction level.
     */
    private function overlayEmblem($card, int $x, int $y, int $size): void
    {
        $path = public_path('branding/favicon-180.png');
        if (! is_file($path) || $size < 24) {
            return;
        }

        $src = @imagecreatefrompng($path);
        if ($src === false) {
            return;
        }

        $centreX = $x + (int) ($size / 2);
        $centreY = $y + (int) ($size / 2);
        $backing = (int) ($size * 1.16);

        $white = imagecolorallocate($card, 255, 255, 255);
        imagefilledellipse($card, $centreX, $centreY, $backing, $backing, $white);

        $emblem = $this->emblemWithTransparentOutside($src, imagesx($src), imagesy($src));
        if ($emblem !== null) {
            imagecopyresampled($card, $emblem, $x, $y, 0, 0, $size, $size, imagesx($emblem), imagesy($emblem));
            imagedestroy($emblem);
        } else {
            imagecopyresampled($card, $src, $x, $y, 0, 0, $size, $size, imagesx($src), imagesy($src));
        }

        imagedestroy($src);
    }

    /**
     * Flood-fill the emblem's outer white ground to transparency from the
     * four corners, stopping at the gold ring, so the square image corners
     * never whiten QR modules while the emblem interior stays opaque white.
     */
    private function emblemWithTransparentOutside($src, int $w, int $h)
    {
        $img = imagecreatetruecolor($w, $h);
        if (! imageistruecolor($src)) {
            imagecopy($img, $src, 0, 0, 0, 0, $w, $h);

            return $img;
        }
        imagecopy($img, $src, 0, 0, 0, 0, $w, $h);
        imagealphablending($img, false);

        $visited = [];
        $stack = [[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]];
        $transparent = imagecolorallocatealpha($img, 255, 255, 255, 127);

        while ($stack !== []) {
            [$px, $py] = array_pop($stack);
            if ($px < 0 || $py < 0 || $px >= $w || $py >= $h) {
                continue;
            }
            $key = $py * $w + $px;
            if (isset($visited[$key])) {
                continue;
            }
            $visited[$key] = true;

            $rgb = imagecolorat($img, $px, $py);
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;
            if ($r >= 244 && $g >= 244 && $b >= 244) {
                imagesetpixel($img, $px, $py, $transparent);
                $stack[] = [$px + 1, $py];
                $stack[] = [$px - 1, $py];
                $stack[] = [$px, $py + 1];
                $stack[] = [$px, $py - 1];
            }
        }

        return $img;
    }

    private function drawCaption($card, int $cardWidth, int $top, int $size): void
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        if (! is_file($font)) {
            return;
        }

        // Auto-fit: never let the approved line exceed the card's inner width.
        $maxWidth = $cardWidth - 64;
        $box = imagettfbbox($size, 0, $font, self::CARD_CAPTION);
        if ($box === false) {
            return;
        }
        $textWidth = abs($box[4] - $box[0]);
        if ($textWidth > $maxWidth && $textWidth > 0) {
            $size = max(14, (int) floor($size * $maxWidth / $textWidth));
            $box = imagettfbbox($size, 0, $font, self::CARD_CAPTION);
            if ($box === false) {
                return;
            }
            $textWidth = abs($box[4] - $box[0]);
        }

        $ink = imagecolorallocate($card, ...self::CARD_INK);
        imagettftext(
            $card,
            $size,
            0,
            (int) (($cardWidth - $textWidth) / 2),
            $top + $size,
            $ink,
            $font,
            self::CARD_CAPTION,
        );
    }
}
