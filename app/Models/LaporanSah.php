<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'dari', 'sampai', 'total_terima', 'total_salur', 'saldo',
    'disahkan_oleh', 'disahkan_pada',
])]
class LaporanSah extends Model
{
    protected $table = 'laporan_sah';

    protected function casts(): array
    {
        return [
            'dari' => 'date',
            'sampai' => 'date',
            'disahkan_pada' => 'datetime',
        ];
    }
}