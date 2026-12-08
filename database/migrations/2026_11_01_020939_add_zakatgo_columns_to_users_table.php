<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
        $table->string('kode_id')->nullable()->unique();
$table->string('nik', 16)->nullable()->unique();
$table->string('no_whatsapp', 20)->nullable()->unique();
$table->enum('peran', ['muzakki', 'admin', 'petugas_verifikasi', 'pimpinan'])->default('muzakki');
$table->enum('status_akun', ['menunggu_otp', 'aktif', 'nonaktif'])->default('menunggu_otp');
$table->string('foto_profil')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['kode_id', 'nik', 'no_whatsapp', 'peran', 'status_akun', 'foto_profil']);
        });
    }
};
