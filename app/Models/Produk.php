<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Produk extends Model
{
    use HasFactory;

    protected $table = 'produk';

    public const KELOMPOK_INVENTORY = 'INVENTORY';
    public const KELOMPOK_SUPPLIES = 'SUPPLIES';
    public const KELOMPOK = ['INVENTORY' => 'Stok Bahan / Inventory', 'SUPPLIES' => 'Supplies'];

    protected $fillable = [
        'kode',
        'nama',
        'kategori_produk_kode',
        'kelompok',
        'satuan_id',
        'track_stok',
        'wajib_lampiran',
        'harga_default',
        'status',
    ];

    protected $casts = [
        'track_stok' => 'boolean',
        'wajib_lampiran' => 'boolean',
        'status' => 'boolean',
    ];

    public function kategoriProduk()
    {
        return $this->belongsTo(KategoriProduk::class, 'kategori_produk_kode', 'kode');
    }

    public function satuan()
    {
        return $this->belongsTo(Satuan::class, 'satuan_id');
    }
}
