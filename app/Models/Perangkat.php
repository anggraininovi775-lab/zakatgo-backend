<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'token', 'token_akses_id', 'platform'])]
class Perangkat extends Model
{
    protected $table = 'perangkat';
}