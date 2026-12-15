<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CekTokenInternal
{
    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = (string) $request->ip();
        $allowedIps = (array) config('services.vps_registrasi.allowed_ips', []);

        if (! in_array('*', $allowedIps, true) && ! in_array($clientIp, $allowedIps, true)) {
            Log::warning('Akses rute internal ditolak karena IP tidak terdaftar.', [
                'ip' => $clientIp,
                'path' => $request->path(),
            ]);

            return response()->json([
                'status' => false,
                'pesan' => 'Akses ditolak: IP tidak diizinkan.',
            ], 403);
        }

        $expectedToken = (string) config('services.vps_registrasi.internal_token');
        $providedToken = (string) $request->header('X-Internal-Token', '');

        if ($expectedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            Log::warning('Akses rute internal ditolak karena token tidak valid.', [
                'ip' => $clientIp,
                'path' => $request->path(),
            ]);

            return response()->json([
                'status' => false,
                'pesan' => 'Akses ditolak: token internal tidak valid.',
            ], 401);
        }

        return $next($request);
    }
}
