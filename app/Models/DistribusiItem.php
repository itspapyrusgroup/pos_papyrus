<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DistribusiItem extends Model
{
    protected $table = 'distribusi_item';

    protected $fillable = ['distribusi_id', 'permintaan_barang_item_id', 'produk_id', 'qty_kirim', 'qty_diterima', 'catatan'];

    public function distribusi() { return $this->belongsTo(Distribusi::class, 'distribusi_id'); }
    public function produk() { return $this->belongsTo(Produk::class, 'produk_id'); }
    public function itemPr() { return $this->belongsTo(PermintaanBarangItem::class, 'permintaan_barang_item_id'); }
}
