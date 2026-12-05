<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\MediaItem;
use App\Models\Profile;
use App\Models\User;
use App\Services\ProfilePhotoOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

/**
 * M-05 — pre-decode image dimension and pixel validation (security correction).
 *
 * GD allocates decode memory from PIXEL dimensions, not file size, so a small
 * compressed file can declare enormous dimensions (decompression bomb). The
 * approved limits — 12,000 px per edge, 14,000,000 total pixels — are enforced
 * from header reads (getimagesize / getimagesizefromstring) BEFORE any GD
 * decode, on both entry points:
 *
 * - member upload: ProfileMediaService::assertValidImageUpload (+ defence-in-depth
 *   re-check inside ProfilePhotoOptimizer::processAndStore)
 * - AI enhancement candidates: ProfilePhotoOptimizer::processRawBytesAndStore
 *
 * The "proof of pre-decode rejection" technique: this suite runs with a
 * 512 MB memory limit; decoding a 20,000 × 20,000 px image would require
 * far more than that and would abort the test with a memory error. A clean
 * validation failure therefore demonstrates the decode never ran.
 */
class ProfilePhotoUploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        ini_set('memory_limit', '512M');
        parent::setUp();
        config(['jannayaks.media.public_disk' => 'public']);
        Storage::fake('public');
        Storage::fake('private_uploads');
    }

    public function test_standard_mobile_photograph_is_accepted_and_optimised(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        // 4000 × 3000 = 12 MP: the typical modern mobile photograph.
        $file = $this->jpegFile('mobile.jpg', 4000, 3000);

        $media = app(\App\Services\ProfileMediaService::class)
            ->uploadProfilePhoto($profile, $file, $member);

        $this->assertSame(MediaItem::REVIEW_PENDING, $media->review_status);
        $this->assertSame('image/jpeg', $media->mime_type);
        $this->assertLessThanOrEqual(1600, max($media->width, $media->height), 'Optimised to the 1,600 px maximum edge.');
        Storage::disk('public')->assertExists($media->storage_path_key);
    }

    public function test_png_and_webp_photographs_continue_to_work(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        $png = $this->gdImage(300, 400, fn ($im) => imagepng($im, null, 6));
        $webp = $this->gdImage(300, 400, fn ($im) => imagewebp($im, null, 80));

        foreach (['a.png' => $png, 'b.webp' => $webp] as $name => $bytes) {
            $file = UploadedFile::fake()->createWithContent($name, $bytes);
            $media = app(\App\Services\ProfileMediaService::class)
                ->uploadProfilePhoto($profile, $file, $member);

            $this->assertSame('image/jpeg', $media->mime_type, $name.' is re-encoded to JPEG.');
        }
    }

    public function test_edge_over_12000_pixels_is_rejected_even_within_pixel_budget(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        // 13,000 × 1,000 = 13 MP: inside the pixel cap, over the edge cap.
        $file = $this->jpegFile('wide.jpg', 13000, 1000);

        try {
            app(\App\Services\ProfileMediaService::class)
                ->uploadProfilePhoto($profile, $file, $member);
            $this->fail('An image over the 12,000 px edge cap must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photo', $e->errors());
        }

        $this->assertSame(0, $profile->media()->count(), 'Nothing stored for a rejected upload.');
    }

    public function test_compressed_file_declaring_enormous_dimensions_is_rejected_before_decode(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        // A few hundred bytes whose header declares 20,000 × 20,000 px
        // (400 MP). Decoding this would demand far more than the 512 MB test
        // memory limit — a clean validation failure proves the rejection
        // happened before the decoder was invoked.
        $file = UploadedFile::fake()->createWithContent('bomb.png', $this->pngWithDimensions(20000, 20000));

        try {
            app(\App\Services\ProfileMediaService::class)
                ->uploadProfilePhoto($profile, $file, $member);
            $this->fail('A header bomb must be rejected before decoding.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photo', $e->errors());
        }

        $this->assertSame(0, $profile->media()->count());
    }

    public function test_image_at_the_approved_pixel_boundary_is_accepted(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        // 7,000 × 2,000 = exactly 14,000,000 px — at, not over, the cap.
        $file = $this->jpegFile('boundary.jpg', 7000, 2000);

        $media = app(\App\Services\ProfileMediaService::class)
            ->uploadProfilePhoto($profile, $file, $member);

        $this->assertLessThanOrEqual(1600, max($media->width, $media->height));
    }

    public function test_disguised_non_image_is_rejected(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        $file = UploadedFile::fake()->createWithContent('payload.jpg', "definitely not an image\n");

        try {
            app(\App\Services\ProfileMediaService::class)
                ->uploadProfilePhoto($profile, $file, $member);
            $this->fail('A disguised non-image must be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photo', $e->errors());
        }
    }

    public function test_corrupt_image_data_is_handled_safely(): void
    {
        [$member, $profile, $application] = $this->readyApplication();

        // Valid JPEG header area, deliberately corrupted entropy data — the
        // header may pass inspection while the decode fails. Either safe
        // outcome (header rejection or processing failure) is acceptable;
        // an unhandled fatal is not.
        $jpeg = $this->jpegFile('corrupt.jpg', 600, 400);
        $bytes = (string) $jpeg->getContent();
        for ($i = 400; $i < 460; $i++) {
            $bytes[$i] = "\x00";
        }
        $corrupt = UploadedFile::fake()->createWithContent('corrupt.jpg', $bytes);

        try {
            app(\App\Services\ProfileMediaService::class)
                ->uploadProfilePhoto($profile, $corrupt, $member);
            $this->addToAssertionCount(1); // decoded despite damage — acceptable
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('photo', $e->errors());
        }
    }

    public function test_oversized_enhancement_candidate_is_rejected_before_decode(): void
    {
        $optimizer = app(ProfilePhotoOptimizer::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('exceeds the supported dimensions');

        // 20,000 × 20,000 px candidate bytes from the (untrusted) AI client —
        // rejected from the header alone. A decode attempt under this suite's
        // 512 MB memory limit would abort the test instead of passing.
        $optimizer->processRawBytesAndStore(
            $this->pngWithDimensions(20000, 20000),
            'public',
            'profiles/1/enhanced-candidate.png',
        );
    }

    public function test_normal_enhancement_candidate_still_processes(): void
    {
        // Real GD-generated PNG bytes — fully decodable by the optimizer.
        $png = $this->gdImage(1200, 900, fn ($im) => imagepng($im, null, 6));

        $result = app(ProfilePhotoOptimizer::class)
            ->processRawBytesAndStore($png, 'public', 'profiles/1/enhanced-candidate.png');

        $this->assertSame('image/jpeg', $result['mime_type']);
        $this->assertLessThanOrEqual(1600, max($result['width'], $result['height']));
        Storage::disk('public')->assertExists($result['path']);
    }

    /* ------------------------------------------------------------ helpers */

    private function readyApplication(): array
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $profile = Profile::query()->create([
            'user_id' => $member->id,
            'status' => 'under_editorial_review',
            'full_name' => 'Photo Limit Subject',
            'display_name' => 'Photo Limit Subject',
            'profession' => '',
            'display_phone_consent' => false,
            'display_email_consent' => false,
        ]);
        $application = Application::factory()->paid()->create([
            'user_id' => $member->id,
            'profile_id' => $profile->id,
            'full_name' => $profile->full_name,
            'package_tier' => 'distinguished',
            'source_method' => 'admin_test_demo',
            'broad_location' => 'Kozhikode',
            'status' => Application::STATUS_AWAITING_EDITORIAL_REVIEW,
        ]);

        return [$member, $profile->fresh(), $application->fresh()];
    }

    /** Real GD-encoded JPEG bytes at the requested dimensions. */
    private function jpegFile(string $name, int $width, int $height): UploadedFile
    {
        $bytes = $this->gdImage($width, $height, fn ($im) => imagejpeg($im, null, 85));

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** Real GD-encoded image bytes in the requested format. */
    private function gdImage(int $width, int $height, callable $encode): string
    {
        $im = imagecreatetruecolor($width, $height);
        // Fill with a gradient so the encoder produces realistic (non-trivial) bytes.
        for ($x = 0; $x < $width; $x += max(1, (int) ($width / 16))) {
            $colour = imagecolorallocate($im, ($x * 7) % 256, 90, 140);
            imagefilledrectangle($im, $x, 0, min($width, $x + (int) ($width / 16)), $height, $colour);
        }
        ob_start();
        $encode($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    /**
     * Minimal structural PNG whose IHDR declares the requested dimensions.
     * Signature + IHDR (with valid CRC) + small IDAT + IEND — enough for
     * header inspection (getimagesize/getimagesizefromstring) to report the
     * declared size, far too little for a real decode of it.
     */
    private function pngWithDimensions(int $width, int $height): string
    {
        $png = "\x89PNG\r\n\x1a\n";

        $ihdr = 'IHDR'.pack('N', $width).pack('N', $height)."\x08\x06\x00\x00\x00";
        $png .= pack('N', 13).$ihdr.pack('N', crc32($ihdr));

        $deflated = gzdeflate(str_repeat("\x00", 8));
        $idat = 'IDAT'.$deflated;
        $png .= pack('N', strlen($deflated)).$idat.pack('N', crc32($idat));

        $png .= pack('N', 0).'IEND'.pack('N', crc32('IEND'));

        return $png;
    }
}
