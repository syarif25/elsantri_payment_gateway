<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogSinkronisasi extends Model
{
    protected $table = 'sync_logs';

    protected $fillable = [
        'kategori',
        'tipe_sync',
        'tapel',
        'jumlah_record',
        'last_synced_at',
        'payload_forward',
        'forwarded_at',
        'forward_attempts',
        'last_forward_error',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_record' => 'integer',
            'last_synced_at' => 'datetime',
            'payload_forward' => 'array',
            'forwarded_at' => 'datetime',
            'forward_attempts' => 'integer',
        ];
    }
}
