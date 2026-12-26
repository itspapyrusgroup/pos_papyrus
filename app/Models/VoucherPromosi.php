<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VoucherPromosi extends Model
{
    use HasFactory;

    protected $table = 'voucher_promosi';

    protected $fillable = [
        'kode',
        'nama',
        'tipe_diskon',
        'nilai_diskon',
        'maksimum_diskon',
        'minimum_pembelian',
        'cabang_id',
        'aktif_mulai',
        'aktif_sampai',
        'aktif_24_jam',
        'jam_mulai',
        'jam_sampai',
        'hari_aktif',
        'kuota',
        'terpakai',
        'status',
    ];

    protected $casts = [
        'aktif_mulai' => 'date',
        'aktif_sampai' => 'date',
        'aktif_24_jam' => 'boolean',
        'hari_aktif' => 'array',
        'status' => 'boolean',
    ];

    public function cabang()
    {
        return $this->belongsTo(Cabang::class, 'cabang_id');
    }

    public function hitungDiskon(float $subtotalEligible): float
    {
        $subtotal = max($subtotalEligible, 0);
        $diskon = $this->tipe_diskon === 'PERSEN'
            ? ($subtotal * ((float) $this->nilai_diskon / 100))
            : (float) $this->nilai_diskon;

        $maksimum = $this->maksimum_diskon !== null ? (float) $this->maksimum_diskon : null;
        if ($maksimum !== null && $maksimum > 0) {
            $diskon = min($diskon, $maksimum);
        }

        return round(max(min($diskon, $subtotal), 0), 2);
    }

    public function cabangs()
    {
        return $this->belongsToMany(Cabang::class, 'voucher_promosi_cabang')
            ->withTimestamps();
    }

    public function produks()
    {
        return $this->belongsToMany(Produk::class, 'voucher_promosi_produk')
            ->withTimestamps();
    }

    public function pakets()
    {
        return $this->belongsToMany(Paket::class, 'voucher_promosi_paket')
            ->withTimestamps();
    }
}
