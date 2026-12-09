<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pemasok extends Model
{
    use HasFactory;

    protected $table = 'pemasok';

    protected $fillable = [
        'kode',
        'nama',
        'kontak',
        'telepon',
        'alamat',
        'npwp',
        'kategori',
        'credit_terms_hari',
        'status',
        'catatan',
        'tipe',
        'whatsapp',
        'email',
        'top_kode',
        'lead_time_hari',
        'rekening_bank',
        'rating_manual',
        'rating_otomatis',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    /** Rating yang ditampilkan: override manual bila ada, selain itu hasil hitung otomatis dari data GR. */
    public function rating(): ?float
    {
        $nilai = $this->rating_manual ?? $this->rating_otomatis;

        return $nilai === null ? null : (float) $nilai;
    }

    public function labelTop(): string
    {
        return config('procurement.top.' . $this->top_kode . '.0', $this->top_kode ?: '-');
    }

    public function labelTipe(): string
    {
        return config('procurement.tipe_vendor.' . $this->tipe, $this->tipe ?: '-');
    }

    public function pesananPembelian()
    {
        return $this->hasMany(PesananPembelian::class, 'pemasok_id');
    }

    public function hargaHistory()
    {
        return $this->hasMany(HargaSupplierHistory::class, 'pemasok_id');
    }
}
