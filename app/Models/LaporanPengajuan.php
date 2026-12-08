<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['dari', 'sampai', 'status', 'diajukan_oleh', 'diajukan_pada'])]
class LaporanPengajuan extends Model
{
    protected $table = 'laporan_pengajuan';

    protected function casts(): array
    {
        return [
            'dari' => 'date',
            'sampai' => 'date',
            'diajukan_pada' => 'datetime',
        ];
    }
}