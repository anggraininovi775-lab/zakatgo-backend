<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
       // DB::statement("ALTER TABLE users MODIFY peran ENUM('muzakki','mustahik','admin','petugas_verifikasi','pimpinan') NOT NULL DEFAULT 'muzakki'");

        Schema::create('pengajuan_mustahik', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('no_kk', 16);
            $table->text('alamat');
            $table->enum('kategori_asnaf', [
                'fakir', 'miskin', 'amil', 'muallaf',
                'riqab', 'gharimin', 'fisabilillah', 'ibnu_sabil',
            ]);
            $table->text('kondisi_ekonomi');
            $table->string('ktp_path');
            $table->string('kk_path');
            $table->string('surat_path');
            $table->enum('status', ['menunggu_verifikasi', 'layak', 'ditolak'])
                ->default('menunggu_verifikasi');
            $table->text('catatan')->nullable();
            $table->string('kode_mst')->nullable()->unique();
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diputuskan_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_mustahik');
        DB::statement("ALTER TABLE users MODIFY peran ENUM('muzakki','admin','petugas_verifikasi','pimpinan') NOT NULL DEFAULT 'muzakki'");
    }
};
