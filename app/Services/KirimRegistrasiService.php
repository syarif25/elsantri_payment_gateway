<?php

namespace App\Services;

use App\Models\LogSinkronisasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class KirimRegistrasiService
{
    public function teruskanLog(LogSinkronisasi $log): bool
    {
        $payload = $log->payload_forward;

        if (empty($payload) || $log->jumlah_record === 0) {
            $log->update([
                'forwarded_at' => now(),
                'last_forward_error' => null,
            ]);

            return true;
        }

        $url = (string) config('services.vps_registrasi.url');
        $token = (string) config('services.vps_registrasi.internal_token');
        $timeout = (int) config('services.vps_registrasi.timeout', 10);

        if ($url === '' || $token === '') {
            $pesan = 'Konfigurasi URL atau token internal VPS Registrasi belum diisi.';
            $this->catatKegagalan($log, $pesan);

            return false;
        }

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders([
                    'X-Internal-Token' => $token,
                ])
                ->post($url, [
                    'log_id' => $log->id,
                    'kategori' => $log->kategori,
                    'tipe_sync' => $log->tipe_sync,
                    'tapel' => $log->tapel,
                    'data' => $payload,
                ]);

            if ($response->successful()) {
                $log->update([
                    'forwarded_at' => now(),
                    'forward_attempts' => min(255, $log->forward_attempts + 1),
                    'last_forward_error' => null,
                ]);

                Log::info('Forward data ke VPS Registrasi berhasil.', [
                    'log_id' => $log->id,
                    'kategori' => $log->kategori,
                    'jumlah_record' => $log->jumlah_record,
                ]);

                return true;
            }

            $pesan = 'HTTP '.$response->status().': '.mb_substr((string) $response->body(), 0, 500);
            $this->catatKegagalan($log, $pesan);

            return false;
        } catch (Throwable $e) {
            $this->catatKegagalan($log, mb_substr($e->getMessage(), 0, 500));

            return false;
        }
    }

    public function kirimUlangTertunda(): array
    {
        $antrean = LogSinkronisasi::query()
            ->whereNull('forwarded_at')
            ->orderBy('id')
            ->get();

        $total = $antrean->count();
        $berhasil = 0;
        $gagal = 0;
        $dilewati = 0;

        foreach ($antrean as $log) {
            if (! $this->siapKirimUlang($log)) {
                $dilewati++;
                continue;
            }

            if ($this->teruskanLog($log)) {
                $berhasil++;
            } else {
                $gagal++;
            }
        }

        return [
            'total' => $total,
            'berhasil' => $berhasil,
            'gagal' => $gagal,
            'dilewati' => $dilewati,
        ];
    }

    public function siapKirimUlang(LogSinkronisasi $log): bool
    {
        if ($log->forward_attempts <= 0) {
            return true;
        }

        // Jeda bertingkat eksponensial dalam menit (1, 2, 4, 8, ... maksimal 60 menit).
        $jedaMenit = min(60, (int) pow(2, $log->forward_attempts - 1));
        $waktuAcuan = $log->updated_at ?? $log->created_at ?? Carbon::now();

        return now()->greaterThanOrEqualTo($waktuAcuan->copy()->addMinutes($jedaMenit));
    }

    private function catatKegagalan(LogSinkronisasi $log, string $pesanError): void
    {
        $percobaan = min(255, $log->forward_attempts + 1);

        $log->update([
            'forward_attempts' => $percobaan,
            'last_forward_error' => $pesanError,
        ]);

        Log::error('Gagal forward data ke VPS Registrasi.', [
            'log_id' => $log->id,
            'kategori' => $log->kategori,
            'percobaan' => $percobaan,
            'error' => $pesanError,
        ]);
    }
}
