<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LogSinkronisasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class CekStatusController extends Controller
{
    public function index(): JsonResponse
    {
        $dbSehat = true;
        $antreanPending = 0;

        try {
            DB::connection()->getPdo();
            $antreanPending = LogSinkronisasi::query()
                ->whereNull('forwarded_at')
                ->count();
        } catch (Throwable) {
            $dbSehat = false;
        }

        $mode = strtoupper((string) Cache::get(
            'sinkron:mode',
            config('services.sinkronisasi.mode_default', 'NORMAL')
        ));

        $tapel = (string) Cache::get(
            'sinkron:tapel',
            config('services.sinkronisasi.tapel_aktif', '2026/2027')
        );

        $statusCode = $dbSehat ? 200 : 503;

        return response()->json([
            'status' => $dbSehat,
            'pesan' => $dbSehat ? 'Layanan aktif.' : 'Koneksi database bermasalah.',
            'data' => [
                'layanan' => config('app.name'),
                'database' => $dbSehat ? 'terhubung' : 'terputus',
                'mode' => $mode,
                'tapel_aktif' => $tapel,
                'terakhir_sinkron' => Cache::get('sinkron:terakhir_jalan'),
                'antrean_pending' => $antreanPending,
                'waktu_server' => now()->toIso8601String(),
            ],
        ], $statusCode);
    }
}
