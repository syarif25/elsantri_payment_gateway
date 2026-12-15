<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->enum('kategori', ['SANTRI', 'UTAP', 'SPP', 'BIAYA_LAIN']);
            $table->enum('tipe_sync', ['BACKFILL', 'SCHEDULED']);
            $table->string('tapel', 20)->index();
            $table->unsignedInteger('jumlah_record')->default(0);
            $table->timestamp('last_synced_at')->index();
            $table->json('payload_forward')->nullable();
            $table->timestamp('forwarded_at')->nullable()->index();
            $table->unsignedTinyInteger('forward_attempts')->default(0);
            $table->text('last_forward_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_logs');
    }
};
