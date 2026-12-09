<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HargaSupplierHistory extends Model
{
    protected $table = 'harga_supplier_history';

    protected $fillable = [
        'pemasok_id', 'produk_id', 'perusahaan_id', 'pesanan_pembelian_id', 'tanggal', 'qty', 'satuan', 'harga', 'nomor_po', 'sumber',
    ];

    protected $casts = ['tanggal' => 'date'];

    public function pemasok()
    {
        return $this->belongsTo(Pemasok::class, 'pemasok_id');
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_id');
    }
}
