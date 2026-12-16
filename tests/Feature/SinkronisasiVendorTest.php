<?php

namespace Tests\Feature;

use App\Models\BayarLain;
use App\Models\BayarSpp;
use App\Models\BayarUtap;
use App\Models\LogSinkronisasi;
use App\Models\Santri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SinkronisasiVendorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.vendor.base_url' => 'https://vendor.test',
            'services.vendor.token' => 'token-vendor-rahasia',
            'services.vendor.timeout' => 10,
            'services.vps_registrasi.url' => 'https://vps.test/api/internal/sinkron-pembayaran',
            'services.vps_registrasi.internal_token' => 'token-internal-rahasia',
            'services.vps_registrasi.timeout' => 10,
            'services.sinkronisasi.tapel_aktif' => '2026/2027',
            'services.sinkronisasi.limit_backfill' => 2,
        ]);

        Http::preventStrayRequests();
    }

    public function test_backfill_awal_berpaginasi_dan_forward_ke_vps(): void
    {
        Http::fake(function (Request $request) {
            if (str_starts_with($request->url(), 'https://vendor.test/api/santri')) {
                $page = (int) ($request->data()['page'] ?? 1);

                if ($page === 1) {
                    return Http::response([
                        'status' => true,
                        'data' => [
                            ['nis' => '2020.02.0909', 'nama_santri' => 'OCHA PUTRI AWALIA', 'updated_at' => '2026-12-09 08:00:00'],
                            ['nis' => '2020.02.0910', 'nama_santri' => 'AHMAD FAUZI', 'updated_at' => '2026-12-09 08:05:00'],
                        ],
                    ], 200);
                }

                return Http::response([
                    'status' => true,
                    'data' => [
                        ['nis' => '2020.02.0911', 'nama_santri' => 'SITI RAHMA', 'updated_at' => '2026-12-09 08:10:00'],
                    ],
                ], 200);
            }

            if (str_starts_with($request->url(), 'https://vendor.test/api/bayar-utap')) {
                return Http::response([
                    'status' => true,
                    'data' => [
                        [
                            'id_transaksi' => 'TRX-UTAP-20261209-001',
                            'tapel' => '2026/2027',
                            'nis' => '2020.02.0909',
                            'nama_santri' => 'OCHA PUTRI AWALIA',
                            'jumlah_utap' => 2275000,
                            'angsuran' => 1000000,
                            'sisa_utap' => 1275000,
                            'status' => 'Belum Lunas',
                            'tgl_bayar' => '2026-12-09',
                            'bank' => 'bri',
                            'updated_at' => '2026-12-09 10:15:00',
                        ],
                    ],
                ], 200);
            }

            if (str_starts_with($request->url(), 'https://vendor.test/api/bayar-spp')) {
                return Http::response([
                    'status' => true,
                    'data' => [
                        [
                            'id_transaksi' => 'TRX-SPP-20261209-001',
                            'tapel' => '2026/2027',
                            'nis' => '2020.02.0909',
                            'nama_santri' => 'OCHA PUTRI AWALIA',
                            'semester' => 'Ganjil',
                            'jumlah_spp' => 1500000,
                            'angsuran' => 750000,
                            'sisa_spp' => 750000,
                            'status' => 'Belum Lunas',
                            'tgl_bayar' => '2026-12-09',
                            'bank' => 'bsi',
                            'updated_at' => '2026-12-09 11:00:00',
                        ],
                    ],
                ], 200);
            }

            if (str_starts_with($request->url(), 'https://vendor.test/api/bayar-lain')) {
                return Http::response([
                    'status' => true,
                    'data' => [
                        [
                            'id_transaksi' => 'TRX-LAIN-20261209-001',
                            'tapel' => '2026/2027',
                            'jenis_biaya' => 'Biaya Ujian',
                            'nis' => '2020.02.0909',
                            'nama_santri' => 'OCHA PUTRI AWALIA',
                            'jumlah_bayar' => 250000,
                            'status' => 'Lunas',
                            'tgl_bayar' => '2026-12-09',
                            'bank' => 'bni',
                            'updated_at' => '2026-12-09 12:00:00',
                        ],
                    ],
                ], 200);
            }

            if ($request->url() === 'https://vps.test/api/internal/sinkron-pembayaran') {
                return Http::response(['status' => true], 200);
            }

            return Http::response([], 404);
        });

        $this->artisan('sinkron:tarik-awal', ['--tapel' => '2026/2027'])
            ->assertExitCode(0);

        $this->assertSame(3, Santri::count());
        $this->assertSame(1, BayarUtap::count());
        $this->assertSame(1, BayarSpp::count());
        $this->assertSame(1, BayarLain::count());

        $this->assertDatabaseHas('sync_logs', [
            'kategori' => 'SANTRI',
            'tipe_sync' => 'BACKFILL',
            'tapel' => '2026/2027',
            'jumlah_record' => 2,
        ]);

        $this->assertDatabaseHas('sync_logs', [
            'kategori' => 'SANTRI',
            'tipe_sync' => 'BACKFILL',
            'tapel' => '2026/2027',
            'jumlah_record' => 1,
        ]);

        $this->assertSame(0, LogSinkronisasi::whereNull('forwarded_at')->count());

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://vps.test/api/internal/sinkron-pembayaran'
                && $request->hasHeader('X-Internal-Token', 'token-internal-rahasia');
        });
    }

    public function test_incremental_pull_multi_angsuran_utap_dan_spp_tidak_saling_menimpa(): void
    {
        LogSinkronisasi::create([
            'kategori' => 'UTAP',
            'tipe_sync' => 'BACKFILL',
            'tapel' => '2026/2027',
            'jumlah_record' => 1,
            'last_synced_at' => '2026-12-09 10:00:00',
            'forwarded_at' => now(),
        ]);

        LogSinkronisasi::create([
            'kategori' => 'SPP',
            'tipe_sync' => 'BACKFILL',
            'tapel' => '2026/2027',
            'jumlah_record' => 1,
            'last_synced_at' => '2026-12-09 10:00:00',
            'forwarded_at' => now(),
        ]);

        Http::fake([
            'https://vendor.test/api/santri*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vendor.test/api/bayar-utap*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id_transaksi' => 'TRX-UTAP-20261209-001',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0909',
                        'nama_santri' => 'OCHA PUTRI AWALIA',
                        'jumlah_utap' => 2275000,
                        'angsuran' => 950000,
                        'sisa_utap' => 1325000,
                        'status' => 'Belum Lunas',
                        'tgl_bayar' => '2026-12-09',
                        'bank' => 'bri',
                        'updated_at' => '2026-12-09 10:15:00',
                    ],
                    [
                        'id_transaksi' => 'TRX-UTAP-20261210-002',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0909',
                        'nama_santri' => 'OCHA PUTRI AWALIA',
                        'jumlah_utap' => 2275000,
                        'angsuran' => 1325000,
                        'sisa_utap' => 0,
                        'status' => 'Lunas',
                        'tgl_bayar' => '2026-12-10',
                        'bank' => 'bsi',
                        'updated_at' => '2026-12-10 09:00:00',
                    ],
                ],
            ], 200),
            'https://vendor.test/api/bayar-spp*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id_transaksi' => 'TRX-SPP-20261210-001',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0909',
                        'nama_santri' => 'OCHA PUTRI AWALIA',
                        'semester' => 'Ganjil',
                        'jumlah_spp' => 1500000,
                        'angsuran' => 750000,
                        'sisa_spp' => 750000,
                        'status' => 'Belum Lunas',
                        'tgl_bayar' => '2026-12-10',
                        'bank' => 'bsi',
                        'updated_at' => '2026-12-10 14:00:00',
                    ],
                    [
                        'id_transaksi' => 'TRX-SPP-20261212-002',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0909',
                        'nama_santri' => 'OCHA PUTRI AWALIA',
                        'semester' => 'Ganjil',
                        'jumlah_spp' => 1500000,
                        'angsuran' => 750000,
                        'sisa_spp' => 0,
                        'status' => 'Lunas',
                        'tgl_bayar' => '2026-12-12',
                        'bank' => 'bni',
                        'updated_at' => '2026-12-12 08:30:00',
                    ],
                ],
            ], 200),
            'https://vendor.test/api/bayar-lain*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vps.test/api/internal/sinkron-pembayaran' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('sinkron:tarik-berkala', ['--tapel' => '2026/2027', '--mode' => 'NORMAL'])
            ->assertExitCode(0);

        $this->assertSame(2, BayarUtap::where('nis', '2020.02.0909')->where('tapel', '2026/2027')->count());
        $this->assertDatabaseHas('bayar_utap', ['id_transaksi' => 'TRX-UTAP-20261209-001', 'sisa_utap' => 1325000]);
        $this->assertDatabaseHas('bayar_utap', ['id_transaksi' => 'TRX-UTAP-20261210-002', 'sisa_utap' => 0]);

        $this->assertSame(2, BayarSpp::where('nis', '2020.02.0909')->where('tapel', '2026/2027')->count());
        $this->assertDatabaseHas('bayar_spp', ['id_transaksi' => 'TRX-SPP-20261210-001', 'sisa_spp' => 750000]);
        $this->assertDatabaseHas('bayar_spp', ['id_transaksi' => 'TRX-SPP-20261212-002', 'sisa_spp' => 0]);

        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://vendor.test/api/bayar-utap')
                && ($request->data()['updated_since'] ?? null) === '2026-12-09 10:00:00';
        });
    }

    public function test_mode_peak_tidak_memanggil_endpoint_santri_tetapi_tetap_memperbarui_nama_santri(): void
    {
        Http::fake([
            'https://vendor.test/api/bayar-utap*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id_transaksi' => 'TRX-UTAP-PEAK-001',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0999',
                        'nama_santri' => 'SANTRI PEAK BARU',
                        'jumlah_utap' => 2000000,
                        'angsuran' => 2000000,
                        'sisa_utap' => 0,
                        'status' => 'Lunas',
                        'tgl_bayar' => '2026-12-15',
                        'bank' => 'bri',
                        'updated_at' => '2026-12-15 13:00:00',
                    ],
                ],
            ], 200),
            'https://vendor.test/api/bayar-spp*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vendor.test/api/bayar-lain*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vps.test/api/internal/sinkron-pembayaran' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('sinkron:tarik-berkala', ['--tapel' => '2026/2027', '--mode' => 'PEAK'])
            ->assertExitCode(0);

        Http::assertNotSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://vendor.test/api/santri');
        });

        $this->assertDatabaseHas('santri', [
            'nis' => '2020.02.0999',
            'nama_santri' => 'SANTRI PEAK BARU',
        ]);
    }

    public function test_anti_tumpuk_lock_melewati_penarikan_saat_lock_aktif(): void
    {
        Http::fake();

        $lock = Cache::lock('kunci_tarik_vendor', 30);
        $this->assertTrue($lock->get());

        try {
            $this->artisan('sinkron:tarik-berkala', ['--tapel' => '2026/2027', '--mode' => 'PEAK'])
                ->assertExitCode(0);

            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_fallback_status_otomatis_saat_vendor_utap_dan_spp_tidak_mengirim_status(): void
    {
        Http::fake([
            'https://vendor.test/api/santri*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vendor.test/api/bayar-utap*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id_transaksi' => 'TRX-UTAP-NOSTATUS-1',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0888',
                        'nama_santri' => 'SANTRI TANPA STATUS',
                        'jumlah_utap' => 2000000,
                        'angsuran' => 500000,
                        'sisa_utap' => 1500000,
                        'tgl_bayar' => '2026-12-15',
                        'bank' => 'bri',
                        'updated_at' => '2026-12-15 08:00:00',
                    ],
                    [
                        'id_transaksi' => 'TRX-UTAP-NOSTATUS-2',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0888',
                        'nama_santri' => 'SANTRI TANPA STATUS',
                        'jumlah_utap' => 2000000,
                        'angsuran' => 1500000,
                        'sisa_utap' => 0,
                        'tgl_bayar' => '2026-12-16',
                        'bank' => 'bsi',
                        'updated_at' => '2026-12-16 08:00:00',
                    ],
                ],
            ], 200),
            'https://vendor.test/api/bayar-spp*' => Http::response([
                'status' => true,
                'data' => [
                    [
                        'id_transaksi' => 'TRX-SPP-NOSTATUS-1',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0888',
                        'nama_santri' => 'SANTRI TANPA STATUS',
                        'semester' => 'Ganjil',
                        'jumlah_spp' => 1500000,
                        'angsuran' => 750000,
                        'sisa_spp' => 750000,
                        'tgl_bayar' => '2026-12-15',
                        'bank' => 'bni',
                        'updated_at' => '2026-12-15 09:00:00',
                    ],
                    [
                        'id_transaksi' => 'TRX-SPP-NOSTATUS-2',
                        'tapel' => '2026/2027',
                        'nis' => '2020.02.0888',
                        'nama_santri' => 'SANTRI TANPA STATUS',
                        'semester' => 'Ganjil',
                        'jumlah_spp' => 1500000,
                        'angsuran' => 750000,
                        'sisa_spp' => 0,
                        'tgl_bayar' => '2026-12-16',
                        'bank' => 'bri',
                        'updated_at' => '2026-12-16 09:00:00',
                    ],
                ],
            ], 200),
            'https://vendor.test/api/bayar-lain*' => Http::response(['status' => true, 'data' => []], 200),
            'https://vps.test/api/internal/sinkron-pembayaran' => Http::response(['status' => true], 200),
        ]);

        $this->artisan('sinkron:tarik-berkala', ['--tapel' => '2026/2027', '--mode' => 'NORMAL'])
            ->assertExitCode(0);

        $this->assertDatabaseHas('bayar_utap', [
            'id_transaksi' => 'TRX-UTAP-NOSTATUS-1',
            'status' => 'Belum Lunas',
        ]);
        $this->assertDatabaseHas('bayar_utap', [
            'id_transaksi' => 'TRX-UTAP-NOSTATUS-2',
            'status' => 'Lunas',
        ]);

        $this->assertDatabaseHas('bayar_spp', [
            'id_transaksi' => 'TRX-SPP-NOSTATUS-1',
            'status' => 'Belum Lunas',
        ]);
        $this->assertDatabaseHas('bayar_spp', [
            'id_transaksi' => 'TRX-SPP-NOSTATUS-2',
            'status' => 'Lunas',
        ]);
    }
}
