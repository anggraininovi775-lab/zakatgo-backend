<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'nomor_baru', 'kode', 'kedaluwarsa_pada', 'terpakai'])]
class GantiNomor extends Model
{
    protected $table = 'ganti_nomor';

    protected function casts(): array
    {
        return [
            'kedaluwarsa_pada' => 'datetime',
            'terpakai' => 'boolean',
        ];
    }
}