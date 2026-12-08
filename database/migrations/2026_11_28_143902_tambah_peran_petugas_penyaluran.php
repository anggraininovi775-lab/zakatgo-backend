<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users MODIFY peran ENUM('muzakki','mustahik','admin','petugas_verifikasi','petugas_penyaluran','pimpinan') NOT NULL DEFAULT 'muzakki'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY peran ENUM('muzakki','mustahik','admin','petugas_verifikasi','pimpinan') NOT NULL DEFAULT 'muzakki'");
    }
};