<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BayarSpp extends Model
{
    protected $table = 'bayar_spp';

    protected $fillable = [
        'id_transaksi',
        'tapel',
        'nis',
        'semester',
        'jumlah_spp',
        'angsuran',
        'sisa_spp',
        'status',
        'tgl_bayar',
        'bank',
        'vendor_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_spp' => 'decimal:2',
            'angsuran' => 'decimal:2',
            'sisa_spp' => 'decimal:2',
            'tgl_bayar' => 'date:Y-m-d',
            'vendor_updated_at' => 'datetime',
        ];
    }

    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'nis', 'nis');
    }
}
