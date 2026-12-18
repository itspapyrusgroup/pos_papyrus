<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FakturPembelian extends Model
{
    use HasFactory;

    protected $table = 'faktur_pembelian';

    protected $fillable = [
        'nomor_faktur',
        'nomor_faktur_supplier',
        'alasan_selisih',
        'dibatalkan_at',
        'dibatalkan_oleh',
        'alasan_batal',
        'pesanan_pembelian_id',
        'pemasok_id',
        'cabang_id',
        'tanggal_faktur',
        'jatuh_tempo',
        'total',
        'dibayar',
        'status',
        'dibuat_oleh',
        'catatan',
    ];

    protected $casts = [
        'tanggal_faktur' => 'date',
        'jatuh_tempo' => 'date',
        'dibatalkan_at' => 'datetime',
    ];

    public function dibatalkan(): bool
    {
        return $this->dibatalkan_at !== null;
    }

    public function sisa(): float
    {
        return $this->dibatalkan() ? 0.0 : max(round((float) $this->total - (float) $this->dibayar, 2), 0);
    }

    public function lewatTempo(): bool
    {
        return !$this->dibatalkan() && $this->sisa() > 0 && $this->jatuh_tempo !== null && $this->jatuh_tempo->lt(today());
    }

    /** Label & kelas status tampilan (mengabaikan enum DB agar pembatalan tidak butuh status baru). */
    public function labelStatus(): string
    {
        return $this->dibatalkan() ? 'Dibatalkan' : match ($this->status) {
            'PAID' => 'Lunas', 'PARTIAL' => 'Dibayar Sebagian', default => 'Belum Dibayar',
        };
    }

    public function kelasStatus(): string
    {
        return $this->dibatalkan() ? 'pp-status-gagal' : match ($this->status) {
            'PAID' => 'pp-status-sukses', 'PARTIAL' => 'pp-status-sebagian', default => 'pp-status-menunggu',
        };
    }

    public function pesananPembelian()
    {
        return $this->belongsTo(PesananPembelian::class, 'pesanan_pembelian_id');
    }

    public function pemasok()
    {
        return $this->belongsTo(Pemasok::class, 'pemasok_id');
    }

    public function cabang()
    {
        return $this->belongsTo(Cabang::class, 'cabang_id');
    }

    public function items()
    {
        return $this->hasMany(FakturPembelianItem::class, 'faktur_pembelian_id');
    }

    public function pembayaran()
    {
        return $this->hasMany(PembayaranPembelian::class, 'faktur_pembelian_id');
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
