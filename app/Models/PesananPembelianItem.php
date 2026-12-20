<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PesananPembelianItem extends Model
{
    use HasFactory;

    protected $table = 'pesanan_pembelian_item';

    protected $fillable = [
        'pesanan_pembelian_id',
        'permintaan_barang_item_id',
        'produk_id',
        'qty',
        'satuan',
        'harga',
        'diskon',
        'harga_jual',
        'subtotal',
        'catatan',
    ];

    public function pesananPembelian()
    {
        return $this->belongsTo(PesananPembelian::class, 'pesanan_pembelian_id');
    }

    public function itemPr()
    {
        return $this->belongsTo(PermintaanBarangItem::class, 'permintaan_barang_item_id');
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_id');
    }

    public function penerimaanItems()
    {
        return $this->hasMany(PenerimaanBarangItem::class, 'pesanan_pembelian_item_id');
    }
}
