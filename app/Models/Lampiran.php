<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lampiran extends Model
{
    protected $table = 'lampiran';

    protected $fillable = [
        'lampiranable_type', 'lampiranable_id', 'jenis', 'nama_asli', 'path', 'mime', 'ukuran', 'diunggah_oleh',
    ];
}
