<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'pengajuan_id', 'nominal', 'jenis_bantuan', 'sumber_dana', 'status', 'kode_dst',
    'dibuat_oleh', 'diputuskan_oleh', 'diputuskan_pada', 'catatan', 'dokumentasi',
    'selesai_pada',
])]
class Penyaluran extends Model
{
    protected $table = 'penyaluran';

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'dokumentasi' => 'array',
            'diputuskan_pada' => 'datetime',
            'selesai_pada' => 'datetime',
        ];
    }
}