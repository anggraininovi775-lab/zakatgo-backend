<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_pengajuan', function (Blueprint $table) {
            $table->id();
            $table->date('dari');
            $table->date('sampai');
            $table->enum('status', ['menunggu', 'disahkan'])->default('menunggu');
            $table->foreignId('diajukan_oleh')->constrained('users');
            $table->timestamp('diajukan_pada');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_pengajuan');
    }
};