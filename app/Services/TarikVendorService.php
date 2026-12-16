<?php

namespace App\Services;

use App\Models\BayarLain;
use App\Models\BayarSpp;
use App\Models\BayarUtap;
use App\Models\LogSinkronisasi;
use App\Models\Santri;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class TarikVendorService
{
    private const ENDPOINT_KATEGORI = [
        'SANTRI' => '/api/santri',
        'UTAP' => '/api/bayar-utap',
        'SPP' => '/api/bayar-spp',
        'BIAYA_LAIN' => '/api/bayar-lain',
    ];

    public function __construct(
        private readonly KirimRegistrasiService $kirimRegistrasi
    ) {}

    public function tarikAwal(string $tapel, ?int $limit = null): array
    {
        return $this->jalankanDenganKunci(function () use ($tapel, $limit): array {
            $perHalaman = $limit ?? (int) config('services.sinkronisasi.limit_backfill', 100);
            $ringkasan = [];

            foreach (array_keys(self::ENDPOINT_KATEGORI) as $kategori) {
                $ringkasan[$kategori] = $this->prosesBackfillKategori($kategori, $tapel, $perHalaman);
            }

            Cache::put('sinkron:terakhir_jalan', now()->toIso8601String(), 86400);

            return [
                'status' => true,
                'terkunci' => false,
                'tipe_sync' => 'BACKFILL',
                'tapel' => $tapel,
                'hasil' => $ringkasan,
            ];
        });
    }

    public function tarikBerkala(string $tapel, string $mode = 'NORMAL'): array
    {
        return $this->jalankanDenganKunci(function () use ($tapel, $mode): array {
            $modeNormalisasi = strtoupper($mode);
            $daftarKategori = $modeNormalisasi === 'PEAK'
                ? ['UTAP', 'SPP', 'BIAYA_LAIN']
                : array_keys(self::ENDPOINT_KATEGORI);

            $ringkasan = [];

            foreach ($daftarKategori as $kategori) {
                $ringkasan[$kategori] = $this->prosesScheduledKategori($kategori, $tapel);
            }

            Cache::put('sinkron:terakhir_jalan', now()->toIso8601String(), 86400);

            return [
                'status' => true,
                'terkunci' => false,
                'tipe_sync' => 'SCHEDULED',
                'mode' => $modeNormalisasi,
                'tapel' => $tapel,
                'hasil' => $ringkasan,
            ];
        });
    }

    private function jalankanDenganKunci(callable $aksi): array
    {
        // Kunci 30 detik agar worker 5-10 detik tidak tumpang tindih saat vendor melambat.
        $lock = Cache::lock('kunci_tarik_vendor', 30);

        if (! $lock->get()) {
            Log::info('Penarikan data vendor dilewati karena lock masih aktif.');

            return [
                'status' => false,
                'terkunci' => true,
                'pesan' => 'Proses penarikan vendor masih berjalan pada worker lain.',
            ];
        }

        try {
            return $aksi();
        } finally {
            $lock->release();
        }
    }

    private function prosesBackfillKategori(string $kategori, string $tapel, int $perHalaman): array
    {
        $halaman = 1;
        $totalRecord = 0;
        $totalForwardSukses = 0;

        try {
            while (true) {
                $respons = $this->panggilEndpointVendor($kategori, [
                    'tapel' => $tapel,
                    'page' => $halaman,
                    'limit' => $perHalaman,
                ]);

                $items = $respons['data'];

                if (count($items) === 0) {
                    if ($halaman === 1) {
                        $this->simpanBatch($kategori, 'BACKFILL', $tapel, []);
                    }

                    break;
                }

                $log = $this->simpanBatch($kategori, 'BACKFILL', $tapel, $items);
                $totalRecord += $log->jumlah_record;

                if ($log->jumlah_record > 0 && $this->kirimRegistrasi->teruskanLog($log)) {
                    $totalForwardSukses++;
                }

                $lastPage = $respons['meta']['last_page'] ?? null;

                if ($lastPage !== null && $halaman >= (int) $lastPage) {
                    break;
                }

                if ($lastPage === null && count($items) < $perHalaman) {
                    break;
                }

                $halaman++;
            }

            return [
                'status' => true,
                'jumlah_record' => $totalRecord,
                'forward_sukses' => $totalForwardSukses,
            ];
        } catch (Throwable $e) {
            Log::error('Gagal backfill kategori dari vendor.', [
                'kategori' => $kategori,
                'tapel' => $tapel,
                'halaman' => $halaman,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => false,
                'jumlah_record' => $totalRecord,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function prosesScheduledKategori(string $kategori, string $tapel): array
    {
        try {
            $cursorTerakhir = LogSinkronisasi::query()
                ->where('kategori', $kategori)
                ->where('tapel', $tapel)
                ->orderByDesc('last_synced_at')
                ->first();

            $query = ['tapel' => $tapel];

            if ($cursorTerakhir !== null && $cursorTerakhir->last_synced_at !== null) {
                $query['updated_since'] = $cursorTerakhir->last_synced_at->format('Y-m-d H:i:s');
            }

            $respons = $this->panggilEndpointVendor($kategori, $query);
            $items = $respons['data'];

            if (count($items) === 0) {
                return [
                    'status' => true,
                    'jumlah_record' => 0,
                    'forward_sukses' => false,
                ];
            }

            $log = $this->simpanBatch($kategori, 'SCHEDULED', $tapel, $items);
            $forwardSukses = $log->jumlah_record > 0
                ? $this->kirimRegistrasi->teruskanLog($log)
                : true;

            return [
                'status' => true,
                'jumlah_record' => $log->jumlah_record,
                'forward_sukses' => $forwardSukses,
            ];
        } catch (Throwable $e) {
            Log::error('Gagal tarik berkala dari vendor.', [
                'kategori' => $kategori,
                'tapel' => $tapel,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => false,
                'jumlah_record' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function panggilEndpointVendor(string $kategori, array $query): array
    {
        $baseUrl = rtrim((string) config('services.vendor.base_url'), '/');
        $token = (string) config('services.vendor.token');
        $timeout = (int) config('services.vendor.timeout', 15);
        $endpoint = self::ENDPOINT_KATEGORI[$kategori];

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException('Konfigurasi base_url atau token API vendor belum diisi.');
        }

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->withToken($token)
            ->get($baseUrl.$endpoint, $query);

        if (! $response->successful()) {
            throw new RuntimeException('Respons vendor gagal dengan status HTTP '.$response->status().'.');
        }

        $json = $response->json();

        if (! is_array($json) || ($json['status'] ?? false) !== true || ! is_array($json['data'] ?? null)) {
            throw new RuntimeException('Format JSON respons vendor tidak valid pada endpoint '.$endpoint.'.');
        }

        return $json;
    }

    private function simpanBatch(string $kategori, string $tipeSync, string $tapel, array $items): LogSinkronisasi
    {
        // Simpan seluruh data dan catat log sinkronisasi secara atomik dalam satu transaksi DB.
        return DB::transaction(function () use ($kategori, $tipeSync, $tapel, $items): LogSinkronisasi {
            $santriMap = [];
            $itemsForward = [];
            $cursorTerbaru = null;

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $vendorUpdatedAt = ! empty($item['updated_at'])
                    ? Carbon::parse($item['updated_at'])
                    : null;

                if ($vendorUpdatedAt !== null && ($cursorTerbaru === null || $vendorUpdatedAt->greaterThan($cursorTerbaru))) {
                    $cursorTerbaru = $vendorUpdatedAt;
                }

                if (! empty($item['nis']) && ! empty($item['nama_santri'])) {
                    $dataSantri = [
                        'nama_santri' => (string) $item['nama_santri'],
                        'vendor_updated_at' => $vendorUpdatedAt,
                    ];

                    Santri::updateOrCreate(
                        ['nis' => (string) $item['nis']],
                        $dataSantri
                    );

                    $santriMap[(string) $item['nis']] = [
                        'nis' => (string) $item['nis'],
                        'nama_santri' => (string) $item['nama_santri'],
                        'vendor_updated_at' => $vendorUpdatedAt?->format('Y-m-d H:i:s'),
                    ];
                }

                $barisForward = $this->simpanItemKategori($kategori, $tapel, $item, $vendorUpdatedAt);

                if ($barisForward !== null) {
                    $itemsForward[] = $barisForward;
                }
            }

            $jumlahRecord = count($itemsForward);
            $lastSyncedAt = $cursorTerbaru ?? now();

            return LogSinkronisasi::create([
                'kategori' => $kategori,
                'tipe_sync' => $tipeSync,
                'tapel' => $tapel,
                'jumlah_record' => $jumlahRecord,
                'last_synced_at' => $lastSyncedAt,
                'payload_forward' => $jumlahRecord > 0 ? [
                    'kategori' => $kategori,
                    'tapel' => $tapel,
                    'santri' => array_values($santriMap),
                    'items' => $itemsForward,
                ] : null,
                'forwarded_at' => $jumlahRecord === 0 ? now() : null,
            ]);
        });
    }

    private function simpanItemKategori(string $kategori, string $tapel, array $item, ?Carbon $vendorUpdatedAt): ?array
    {
        if ($kategori === 'SANTRI') {
            if (empty($item['nis']) || empty($item['nama_santri'])) {
                return null;
            }

            return [
                'nis' => (string) $item['nis'],
                'nama_santri' => (string) $item['nama_santri'],
                'vendor_updated_at' => $vendorUpdatedAt?->format('Y-m-d H:i:s'),
            ];
        }

        if (empty($item['id_transaksi']) || empty($item['nis'])) {
            return null;
        }

        $idTransaksi = (string) $item['id_transaksi'];
        $tapelItem = (string) ($item['tapel'] ?? $tapel);
        $nis = (string) $item['nis'];
        $bank = isset($item['bank']) ? (string) $item['bank'] : null;

        if ($kategori === 'UTAP') {
            $data = [
                'tapel' => $tapelItem,
                'nis' => $nis,
                'jumlah_utap' => $item['jumlah_utap'],
                'angsuran' => $item['angsuran'],
                'sisa_utap' => $item['sisa_utap'],
                'status' => (string) ($item['status'] ?? (((int) ($item['sisa_utap'] ?? 0) <= 0) ? 'Lunas' : 'Belum Lunas')),
                'tgl_bayar' => (string) $item['tgl_bayar'],
                'bank' => $bank,
                'vendor_updated_at' => $vendorUpdatedAt,
            ];

            BayarUtap::updateOrCreate(['id_transaksi' => $idTransaksi], $data);

            return array_merge(['id_transaksi' => $idTransaksi], $data, [
                'vendor_updated_at' => $vendorUpdatedAt?->format('Y-m-d H:i:s'),
            ]);
        }

        if ($kategori === 'SPP') {
            $data = [
                'tapel' => $tapelItem,
                'nis' => $nis,
                'semester' => (string) $item['semester'],
                'jumlah_spp' => $item['jumlah_spp'],
                'angsuran' => $item['angsuran'],
                'sisa_spp' => $item['sisa_spp'],
                'status' => (string) ($item['status'] ?? (((int) ($item['sisa_spp'] ?? 0) <= 0) ? 'Lunas' : 'Belum Lunas')),
                'tgl_bayar' => (string) $item['tgl_bayar'],
                'bank' => $bank,
                'vendor_updated_at' => $vendorUpdatedAt,
            ];

            BayarSpp::updateOrCreate(['id_transaksi' => $idTransaksi], $data);

            return array_merge(['id_transaksi' => $idTransaksi], $data, [
                'vendor_updated_at' => $vendorUpdatedAt?->format('Y-m-d H:i:s'),
            ]);
        }

        if ($kategori === 'BIAYA_LAIN') {
            $data = [
                'tapel' => $tapelItem,
                'jenis_biaya' => (string) $item['jenis_biaya'],
                'nis' => $nis,
                'jumlah_bayar' => $item['jumlah_bayar'],
                'status' => (string) $item['status'],
                'tgl_bayar' => (string) $item['tgl_bayar'],
                'bank' => $bank,
                'vendor_updated_at' => $vendorUpdatedAt,
            ];

            BayarLain::updateOrCreate(['id_transaksi' => $idTransaksi], $data);

            return array_merge(['id_transaksi' => $idTransaksi], $data, [
                'vendor_updated_at' => $vendorUpdatedAt?->format('Y-m-d H:i:s'),
            ]);
        }

        return null;
    }
}
