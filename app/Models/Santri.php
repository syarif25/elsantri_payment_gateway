<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Santri extends Model
{
    protected $table = 'santri';

    protected $fillable = [
        'nis',
        'nama_santri',
        'vendor_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'vendor_updated_at' => 'datetime',
        ];
    }

    public function bayarUtap(): HasMany
    {
        return $this->hasMany(BayarUtap::class, 'nis', 'nis');
    }

    public function bayarSpp(): HasMany
    {
        return $this->hasMany(BayarSpp::class, 'nis', 'nis');
    }

    public function bayarLain(): HasMany
    {
        return $this->hasMany(BayarLain::class, 'nis', 'nis');
    }
}
