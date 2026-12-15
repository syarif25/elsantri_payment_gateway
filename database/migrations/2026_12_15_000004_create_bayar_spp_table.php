<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bayar_spp', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('id_transaksi', 64)->unique();
            $table->string('tapel', 20)->index();
            $table->string('nis', 30)->index();
            $table->string('semester', 20);
            $table->decimal('jumlah_spp', 15, 2);
            $table->decimal('angsuran', 15, 2);
            $table->decimal('sisa_spp', 15, 2);
            $table->string('status', 30);
            $table->date('tgl_bayar');
            $table->string('bank', 50)->nullable();
            $table->timestamp('vendor_updated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bayar_spp');
    }
};
