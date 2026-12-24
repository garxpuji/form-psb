<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KtpOcrTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_inactive_user_cannot_scan_ktp(): void
    {
        config()->set('services.ktp_ocr.enabled', true);

        $photo = UploadedFile::fake()->image('ktp.jpg', 800, 500);

        $this->post(route('psb.scan-ktp'), ['foto_ktp_pelanggan' => $photo])
            ->assertRedirect(route('login'));

        $inactive = User::factory()->create([
            'username' => 'teknisi_nonaktif',
            'role' => 'teknisi',
            'is_active' => false,
        ]);

        $this->actingAs($inactive)
            ->postJson(route('psb.scan-ktp'), ['foto_ktp_pelanggan' => $photo])
            ->assertRedirect(route('login'));
    }

    public function test_scan_ktp_returns_503_when_feature_disabled(): void
    {
        config()->set('services.ktp_ocr.enabled', false);

        $user = User::factory()->create([
            'username' => 'teknisi_ocr_off',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $photo = UploadedFile::fake()->image('ktp.jpg', 800, 500);

        $this->actingAs($user)
            ->postJson(route('psb.scan-ktp'), ['foto_ktp_pelanggan' => $photo])
            ->assertStatus(503)
            ->assertJson([
                'ok' => false,
                'nama' => null,
            ]);
    }

    public function test_scan_ktp_validates_image_upload(): void
    {
        config()->set('services.ktp_ocr.enabled', true);

        $user = User::factory()->create([
            'username' => 'teknisi_ocr_val',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $notImage = UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf');

        $this->actingAs($user)
            ->postJson(route('psb.scan-ktp'), ['foto_ktp_pelanggan' => $notImage])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['foto_ktp_pelanggan']);
    }

    public function test_scan_ktp_extracts_and_sanitizes_name_from_local_service(): void
    {
        config()->set('services.ktp_ocr.enabled', true);
        config()->set('services.ktp_ocr.url', 'http://127.0.0.1:8765');

        Http::fake([
            'http://127.0.0.1:8765/scan-ktp' => Http::response([
                'ok' => true,
                'nama' => '  budi   santoso 123! ',
                'confidence' => 0.9642,
            ], 200),
        ]);

        $user = User::factory()->create([
            'username' => 'teknisi_ocr_ok',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $photo = UploadedFile::fake()->image('ktp.jpg', 1000, 630);

        $this->actingAs($user)
            ->postJson(route('psb.scan-ktp'), ['foto_ktp_pelanggan' => $photo])
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'nama' => 'BUDI SANTOSO',
                'confidence' => 0.9642,
            ]);

        Http::assertSentCount(1);
    }

    public function test_scan_ktp_falls_back_gracefully_when_local_service_is_unreachable(): void
    {
        config()->set('services.ktp_ocr.enabled', true);
        config()->set('services.ktp_ocr.url', 'http://127.0.0.1:8765');

        Http::fake([
            'http://127.0.0.1:8765/scan-ktp' => fn () => throw new ConnectionException('Connection refused'),
        ]);

        $user = User::factory()->create([
            'username' => 'teknisi_ocr_down',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $photo = UploadedFile::fake()->image('ktp.jpg', 800, 500);

        $this->actingAs($user)
            ->postJson(route('psb.scan-ktp'), ['foto_ktp_pelanggan' => $photo])
            ->assertOk()
            ->assertJson([
                'ok' => false,
                'nama' => null,
            ]);
    }

    public function test_psb_create_view_shows_scan_ktp_button_when_enabled(): void
    {
        config()->set('services.ktp_ocr.enabled', true);

        $user = User::factory()->create([
            'username' => 'teknisi_view_ocr',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('psb.create'))
            ->assertOk()
            ->assertSee('Scan KTP')
            ->assertSee('"ktpOcrEnabled":true', false);
    }
}
