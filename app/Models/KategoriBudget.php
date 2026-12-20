<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KategoriBudget extends Model
{
    protected $table = 'kategori_budget';

    protected $fillable = ['kode', 'nama', 'status'];

    protected $casts = ['status' => 'boolean'];
}
