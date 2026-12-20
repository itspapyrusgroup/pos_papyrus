<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PermintaanBarangItem extends Model
{
    use HasFactory;

    protected $table = 'permintaan_barang_item';

    protected $fillable = [
        'permintaan_barang_id',
        'produk_id',
        'is_item_baru',
        'nama_bebas',
        'satuan',
        'qty',
        'harga_estimasi',
        'subtotal',
        'qty_disetujui',
        'catatan',
        'catatan_approver',
        'pemasok_usulan_id',
        'qty_po',
        'qty_diterima',
        'qty_didistribusi',
    ];

    protected $casts = [
        'is_item_baru' => 'boolean',
    ];

    public function permintaanBarang()
    {
        return $this->belongsTo(PermintaanBarang::class, 'permintaan_barang_id');
    }

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_id');
    }

    public function pemasokUsulan()
    {
        return $this->belongsTo(Pemasok::class, 'pemasok_usulan_id');
    }

    /** Qty yang berlaku: hasil persetujuan bila ada, selain itu qty yang diminta. */
    public function qtyEfektif(): float
    {
        return (float) ($this->qty_disetujui ?? $this->qty);
    }

    public function namaTampil(): string
    {
        return $this->produk?->nama ?? $this->nama_bebas ?? '-';
    }

    public function kodeTampil(): ?string
    {
        return $this->produk?->kode;
    }
}
