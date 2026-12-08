<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaksi', function (Blueprint $table) {
            $table->id();
            $table->string('kode_trx')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('jenis_zakat', ['fitrah', 'maal', 'profesi', 'infak']);
            $table->unsignedBigInteger('nominal');
            $table->enum('metode', ['transfer', 'qris', 'tunai']);
            $table->enum('status', [
                'menunggu_pembayaran',
                'menunggu_verifikasi',
                'disetujui',
                'ditolak',
                'kedaluwarsa',
            ])->default('menunggu_pembayaran');
            $table->string('bukti_path')->nullable();
            $table->timestamp('batas_unggah');
            $table->text('catatan_penolakan')->nullable();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi');
    }
};