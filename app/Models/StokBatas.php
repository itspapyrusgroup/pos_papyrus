<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StokBatas extends Model
{
    protected $table = 'stok_batas';

    protected $fillable = ['produk_id', 'cabang_id', 'stok_minimum', 'stok_maksimum'];
}
