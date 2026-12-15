<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

$intervalNormalMenit = max(1, min(30, (int) config('services.sinkronisasi.interval_normal_menit', 15)));

Schedule::command('sinkron:tarik-berkala')
    ->cron("*/{$intervalNormalMenit} * * * *")
    ->withoutOverlapping()
    ->when(function (): bool {
        $mode = strtoupper((string) Cache::get(
            'sinkron:mode',
            config('services.sinkronisasi.mode_default', 'NORMAL')
        ));

        return $mode === 'NORMAL';
    });

Schedule::command('sinkron:kirim-ulang')
    ->everyMinute()
    ->withoutOverlapping();
