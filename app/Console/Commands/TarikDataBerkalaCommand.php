<?php

namespace App\Console\Commands;

use App\Services\TarikVendorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class TarikDataBerkalaCommand extends Command
{
    protected $signature = 'sinkron:tarik-berkala
                            {--tapel= : Tahun pelajaran aktif}
                            {--mode= : Paksa mode NORMAL atau PEAK}
                            {--worker : Jalankan berulang untuk worker Supervisor mode PEAK}';

    protected $description = 'Menarik pembaruan data santri dan transaksi angsuran dari vendor secara berkala.';

    public function handle(TarikVendorService $tarikVendor): int
    {
        if ($this->option('worker')) {
            return $this->jalankanWorker($tarikVendor);
        }

        $tapel = $this->ambilTapelAktif();
        $mode = $this->ambilModeAktif();

        $hasil = $tarikVendor->tarikBerkala($tapel, $mode);

        if ($hasil['terkunci'] ?? false) {
            $this->warn((string) ($hasil['pesan'] ?? 'Penarikan dilewati karena lock aktif.'));

            return self::SUCCESS;
        }

        $semuaSukses = true;

        foreach ($hasil['hasil'] ?? [] as $kategori => $detail) {
            if ($detail['status'] ?? false) {
                $jumlah = (int) ($detail['jumlah_record'] ?? 0);
                $this->line("[{$mode}][{$kategori}] {$jumlah} record baru.");
            } else {
                $semuaSukses = false;
                $error = (string) ($detail['error'] ?? 'Kesalahan tidak diketahui.');
                $this->error("[{$mode}][{$kategori}] Gagal: {$error}");
            }
        }

        return $semuaSukses ? self::SUCCESS : self::FAILURE;
    }

    private function jalankanWorker(TarikVendorService $tarikVendor): int
    {
        $berjalan = true;

        if (function_exists('pcntl_async_signals')) {
            $this->trap([SIGTERM, SIGINT], function () use (&$berjalan): void {
                $berjalan = false;
            });
        }

        $intervalDetik = max(5, (int) config('services.sinkronisasi.interval_peak_detik', 5));
        $this->info("Worker polling PEAK aktif dengan jeda {$intervalDetik} detik.");

        while ($berjalan) {
            $mode = $this->ambilModeAktif();

            if ($mode === 'PEAK') {
                $tapel = $this->ambilTapelAktif();
                $tarikVendor->tarikBerkala($tapel, 'PEAK');
                sleep($intervalDetik);
            } else {
                // Saat mode NORMAL, scheduler cron menangani penarikan tiap 15-30 menit.
                sleep(10);
            }
        }

        $this->info('Worker polling dihentikan dengan aman.');

        return self::SUCCESS;
    }

    private function ambilTapelAktif(): string
    {
        return (string) ($this->option('tapel')
            ?: Cache::get('sinkron:tapel', config('services.sinkronisasi.tapel_aktif', '2026/2027')));
    }

    private function ambilModeAktif(): string
    {
        return strtoupper((string) ($this->option('mode')
            ?: Cache::get('sinkron:mode', config('services.sinkronisasi.mode_default', 'NORMAL'))));
    }
}
