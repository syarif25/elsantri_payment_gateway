<?php

namespace Tests\Feature;

use App\Models\LogSinkronisasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KirimUlangRegistrasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.vendor.base_url' => 'https://vendor.test',
            'services.vendor.token' => 'token-vendor-rahasia',
            'services.vps_registrasi.url' => 'https://vps.test/api/internal/sinkron-pembayaran',
            'services.vps_registrasi.internal_token' => 'token-internal-rahasia',
            'services.vps_registrasi.timeout' => 10,
            'services.sinkronisasi.tapel_aktif' => '2026/2027',
        ]);

        Http::preventStrayRequests();
    }

    public function test_auto_retry_saat_vps_registrasi_down_lalu_pulih_dengan_exponential_backoff(): void
    {
        Http::fake([
            'https://vendor.test/api/santri*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vendor.test/api/bayar-utap*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id_transaksi' => 'TRX-UTAP-RETRY-001',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0909',
                        'nama_santri' => 'OCHA PUTRI AWALIA',
                        'jumlah_utap' => 2275000,
                        'angsuran' => 1000000,
                        'sisa_utap' => 1275000,
                        'status' => 'Belum Lunas',
                        'tgl_bayar' => '2026-12-15',
                        'bank' => 'bri',
                        'updated_at' => '2026-12-15 13:10:00',
                    ],
                ],
            ], 200),
            'https://vendor.test/api/bayar-spp*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vendor.test/api/bayar-lain*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vps.test/api/internal/sinkron-pembayaran' => Http::sequence()
                ->push(['status' => false, 'message' => 'Server Error'], 500)
                ->push(['status' => true], 200),
        ]);

        // Langkah 1: Penarikan berhasil, tetapi VPS Registrasi sedang down (HTTP 500).
        $this->artisan('sinkron:tarik-berkala', ['--tapel' => '2026/2027', '--mode' => 'NORMAL'])
            ->assertExitCode(0);

        $log = LogSinkronisasi::where('kategori', 'UTAP')->firstOrFail();
        $this->assertNull($log->forwarded_at);
        $this->assertSame(1, $log->forward_attempts);
        $this->assertNotNull($log->last_forward_error);

        // Langkah 2: Langsung kirim ulang sebelum jeda 1 menit berakhir -> harus dilewati (backoff).
        $this->artisan('sinkron:kirim-ulang')
            ->assertExitCode(0);

        $log->refresh();
        $this->assertNull($log->forwarded_at);
        $this->assertSame(1, $log->forward_attempts);

        // Langkah 3: Geser waktu 2 menit ke depan saat VPS sudah pulih -> harus sukses terforward.
        $this->travel(2)->minutes();

        $this->artisan('sinkron:kirim-ulang')
            ->assertExitCode(0);

        $log->refresh();
        $this->assertNotNull($log->forwarded_at);
        $this->assertSame(2, $log->forward_attempts);
        $this->assertNull($log->last_forward_error);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://vps.test/api/internal/sinkron-pembayaran'
                && $request->hasHeader('X-Internal-Token', 'token-internal-rahasia');
        });
    }
}
