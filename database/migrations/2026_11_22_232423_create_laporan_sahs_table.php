<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_sah', function (Blueprint $table) {
            $table->id();
            $table->date('dari');
            $table->date('sampai');
            $table->unsignedBigInteger('total_terima');
            $table->unsignedBigInteger('total_salur');
            $table->bigInteger('saldo');
            $table->foreignId('disahkan_oleh')->constrained('users');
            $table->timestamp('disahkan_pada');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_sah');
    }
};