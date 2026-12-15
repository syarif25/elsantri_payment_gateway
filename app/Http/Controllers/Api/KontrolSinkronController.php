<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LogSinkronisasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class KontrolSinkronController extends Controller
{
    public function status(): JsonResponse
    {
        $mode = strtoupper((string) Cache::get(
            'sinkron:mode',
            config('services.sinkronisasi.mode_default', 'NORMAL')
        ));

        $tapel = (string) Cache::get(
            'sinkron:tapel',
            config('services.sinkronisasi.tapel_aktif', '2026/2027')
        );

        return response()->json([
            'status' => true,
            'pesan' => 'Status sinkronisasi berhasil diambil.',
            'data' => [
                'mode' => $mode,
                'tapel_aktif' => $tapel,
                'terakhir_sinkron' => Cache::get('sinkron:terakhir_jalan'),
                'antrean_pending' => LogSinkronisasi::query()->whereNull('forwarded_at')->count(),
            ],
        ]);
    }

    public function ubahMode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:NORMAL,PEAK,normal,peak'],
            'tapel' => ['nullable', 'string', 'max:20'],
        ], [
            'mode.required' => 'Parameter mode wajib diisi.',
            'mode.in' => 'Mode harus bernilai NORMAL atau PEAK.',
            'tapel.max' => 'Parameter tapel maksimal 20 karakter.',
        ]);

        $mode = strtoupper((string) $validated['mode']);
        Cache::forever('sinkron:mode', $mode);

        if (! empty($validated['tapel'])) {
            Cache::forever('sinkron:tapel', (string) $validated['tapel']);
        }

        $tapel = (string) Cache::get(
            'sinkron:tapel',
            config('services.sinkronisasi.tapel_aktif', '2026/2027')
        );

        Log::info('Mode sinkronisasi diubah melalui endpoint internal.', [
            'mode' => $mode,
            'tapel' => $tapel,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'status' => true,
            'pesan' => "Mode sinkronisasi berhasil diubah ke {$mode}.",
            'data' => [
                'mode' => $mode,
                'tapel_aktif' => $tapel,
            ],
        ]);
    }
}
