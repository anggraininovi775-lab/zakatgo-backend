<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penyaluran', function (Blueprint $table) {
            $table->enum('jenis_bantuan', ['tunai', 'sembako', 'pendidikan', 'kesehatan', 'modal_usaha'])
                ->default('tunai')
                ->after('nominal');
            $table->enum('sumber_dana', ['fitrah', 'maal', 'profesi', 'infak'])
                ->default('maal')
                ->after('jenis_bantuan');
        });

        Schema::table('pengajuan_mustahik', function (Blueprint $table) {
            $table->foreignId('dicek_oleh')
                ->nullable()
                ->after('status')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('dicek_pada')->nullable()->after('dicek_oleh');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_mustahik', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dicek_oleh');
            $table->dropColumn('dicek_pada');
        });

        Schema::table('penyaluran', function (Blueprint $table) {
            $table->dropColumn(['jenis_bantuan', 'sumber_dana']);
        });
    }
};