<?php

namespace Tests\Feature;

use App\Models\LogSinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ApiInternalDanHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.vps_registrasi.internal_token' => 'token-internal-rahasia',
            'services.vps_registrasi.allowed_ips' => ['127.0.0.1', '10.10.10.5'],
            'services.sinkronisasi.tapel_aktif' => '2026/2027',
            'services.sinkronisasi.mode_default' => 'NORMAL',
        ]);
    }

    public function test_health_check_mengembalikan_status_layanan(): void
    {
        LogSinkronisasi::create([
            'kategori' => 'UTAP',
            'tipe_sync' => 'SCHEDULED',
            'tapel' => '2026/2027',
            'jumlah_record' => 1,
            'last_synced_at' => now(),
            'forwarded_at' => null,
        ]);

        $response = $this->get('/api/v1/health');

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'pesan' => 'Layanan aktif.',
                'data' => [
                    'database' => 'terhubung',
                    'mode' => 'NORMAL',
                    'tapel_aktif' => '2026/2027',
                    'antrean_pending' => 1,
                ],
            ]);
    }

    public function test_rute_internal_menolak_ip_tidak_terdaftar_dan_token_tidak_valid(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.99'])
            ->withHeaders(['X-Internal-Token' => 'token-internal-rahasia'])
            ->get('/api/v1/internal/sinkron/status')
            ->assertStatus(403)
            ->assertJson([
                'status' => false,
                'pesan' => 'Akses ditolak: IP tidak diizinkan.',
            ]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.5'])
            ->withHeaders(['X-Internal-Token' => 'token-salah'])
            ->get('/api/v1/internal/sinkron/status')
            ->assertStatus(401)
            ->assertJson([
                'status' => false,
                'pesan' => 'Akses ditolak: token internal tidak valid.',
            ]);
    }

    public function test_switch_mode_normal_dan_peak_serta_validasi_json(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.5'])
            ->withHeaders(['X-Internal-Token' => 'token-internal-rahasia'])
            ->post('/api/v1/internal/sinkron/mode', [
                'mode' => 'PEAK',
                'tapel' => '2026/2027',
            ])
            ->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data' => [
                    'mode' => 'PEAK',
                    'tapel_aktif' => '2026/2027',
                ],
            ]);

        $this->assertSame('PEAK', Cache::get('sinkron:mode'));

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.5'])
            ->withHeaders(['X-Internal-Token' => 'token-internal-rahasia'])
            ->post('/api/v1/internal/sinkron/mode', [
                'mode' => 'SALAH',
            ])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message', 'errors' => ['mode']]);
    }
}
