<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user_id', 'no_kk', 'alamat', 'kategori_asnaf', 'kondisi_ekonomi',
    'ktp_path', 'kk_path', 'surat_path', 'status', 'dicek_oleh', 'dicek_pada',
    'catatan', 'kode_mst', 'diputuskan_oleh', 'diputuskan_pada',
])]
class PengajuanMustahik extends Model
{
    protected $table = 'pengajuan_mustahik';

    protected function casts(): array
    {
        return [
            'dicek_pada' => 'datetime',
            'diputuskan_pada' => 'datetime',
        ];
    }
}