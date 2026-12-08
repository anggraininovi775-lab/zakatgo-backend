<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penyaluran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pengajuan_id')->constrained('pengajuan_mustahik')->cascadeOnDelete();
            $table->unsignedBigInteger('nominal');
            $table->enum('status', ['menunggu_pimpinan', 'ditolak', 'dalam_proses', 'selesai'])
                ->default('menunggu_pimpinan');
            $table->string('kode_dst')->nullable()->unique();
            $table->foreignId('dibuat_oleh')->constrained('users');
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->text('catatan')->nullable();
            $table->json('dokumentasi')->nullable();
            $table->timestamp('selesai_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penyaluran');
    }
};