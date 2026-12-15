<?php

namespace App\Console\Commands;

use App\Services\TarikVendorService;
use Illuminate\Console\Command;

class TarikDataAwalCommand extends Command
{
    protected $signature = 'sinkron:tarik-awal
                            {--tapel= : Tahun pelajaran, contoh 2026}
                            {--limit= : Batas data per halaman paginasi}';

    protected $description = 'Menarik seluruh data awal santri dan transaksi dari Elsantri (backfill).';

    public function handle(TarikVendorService $tarikVendor): int
    {
        $tapel = (string) ($this->option('tapel') ?: config('services.sinkronisasi.tapel_aktif', '2026'));
        $limitOpsi = $this->option('limit');
        $limit = $limitOpsi !== null && $limitOpsi !== '' ? (int) $limitOpsi : null;

        $this->info("Memulai tarik data awal untuk tapel {$tapel}.");

        $hasil = $tarikVendor->tarikAwal($tapel, $limit);

        if ($hasil['terkunci'] ?? false) {
            $this->warn((string) ($hasil['pesan'] ?? 'Proses penarikan vendor sedang terkunci.'));

            return self::FAILURE;
        }

        $semuaSukses = true;

        foreach ($hasil['hasil'] ?? [] as $kategori => $detail) {
            if ($detail['status'] ?? false) {
                $jumlah = (int) ($detail['jumlah_record'] ?? 0);
                $this->line("[{$kategori}] Berhasil menarik {$jumlah} record.");
            } else {
                $semuaSukses = false;
                $error = (string) ($detail['error'] ?? 'Kesalahan tidak diketahui.');
                $this->error("[{$kategori}] Gagal: {$error}");
            }
        }

        return $semuaSukses ? self::SUCCESS : self::FAILURE;
    }
}
