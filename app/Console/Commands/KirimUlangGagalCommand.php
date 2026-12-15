<?php

namespace App\Console\Commands;

use App\Services\KirimRegistrasiService;
use Illuminate\Console\Command;

class KirimUlangGagalCommand extends Command
{
    protected $signature = 'sinkron:kirim-ulang';

    protected $description = 'Mengirim ulang baris sync_logs yang belum berhasil diteruskan ke VPS Registrasi.';

    public function handle(KirimRegistrasiService $kirimRegistrasi): int
    {
        $ringkasan = $kirimRegistrasi->kirimUlangTertunda();

        $this->info(sprintf(
            'Kirim ulang selesai. Total antrean: %d, berhasil: %d, gagal: %d, dilewati (backoff): %d.',
            $ringkasan['total'],
            $ringkasan['berhasil'],
            $ringkasan['gagal'],
            $ringkasan['dilewati']
        ));

        return self::SUCCESS;
    }
}
