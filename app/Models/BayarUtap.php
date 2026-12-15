<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BayarUtap extends Model
{
    protected $table = 'bayar_utap';

    protected $fillable = [
        'id_transaksi',
        'tapel',
        'nis',
        'jumlah_utap',
        'angsuran',
        'sisa_utap',
        'status',
        'tgl_bayar',
        'bank',
        'vendor_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_utap' => 'decimal:2',
            'angsuran' => 'decimal:2',
            'sisa_utap' => 'decimal:2',
            'tgl_bayar' => 'date:Y-m-d',
            'vendor_updated_at' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'nis', 'nis');
    }
}
