<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BayarLain extends Model
{
    protected $table = 'bayar_lain';

    protected $fillable = [
        'id_transaksi',
        'tapel',
        'jenis_biaya',
        'nis',
        'jumlah_bayar',
        'status',
        'tgl_bayar',
        'bank',
        'vendor_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_bayar' => 'decimal:2',
            'tgl_bayar' => 'date:Y-m-d',
            'vendor_updated_at' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'nis', 'nis');
    }
}
