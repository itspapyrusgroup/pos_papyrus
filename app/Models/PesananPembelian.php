<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PesananPembelian extends Model
{
    use HasFactory;

    protected $table = 'pesanan_pembelian';

    protected $fillable = [
        'nomor_po',
        'permintaan_barang_id',
        'pemasok_id',
        'cabang_id',
        'tanggal_po',
        'tanggal_kirim',
        'status',
        'dibuat_oleh',
        'catatan',
        'perusahaan_id', 'tipe', 'estimasi_tiba', 'top_kode', 'subtotal', 'diskon', 'ppn_aktif', 'ppn_nilai', 'ongkir',
        'biaya_lain', 'grand_total', 'catatan_supplier', 'versi', 'po_sebelumnya_id', 'diterbitkan_at', 'diterbitkan_oleh',
        'dibatalkan_at', 'alasan_batal', 'nama_toko', 'nomor_pesanan_marketplace', 'link_pesanan', 'bukti_bayar_path', 'bukti_bayar_nama',
    ];

    protected $casts = [
        'tanggal_po' => 'date',
        'tanggal_kirim' => 'date',
        'estimasi_tiba' => 'date',
        'ppn_aktif' => 'boolean',
        'diterbitkan_at' => 'datetime',
        'dibatalkan_at' => 'datetime',
    ];

    public const DRAFT = 'DRAFT';
    public const DITERBITKAN = 'ORDERED';
    public const SEBAGIAN = 'PARTIAL_RECEIVED';
    public const DITERIMA = 'RECEIVED';
    public const DITUTUP = 'CLOSED';
    public const DIBATALKAN = 'CANCELLED';

    public const LABEL = [
        'DRAFT' => 'Draft', 'ORDERED' => 'Diterbitkan', 'PARTIAL_RECEIVED' => 'Sebagian Diterima',
        'RECEIVED' => 'Diterima Penuh', 'CLOSED' => 'Ditutup', 'CANCELLED' => 'Dibatalkan',
    ];

    public static function labelStatus(string $status): string
    {
        return self::LABEL[$status] ?? $status;
    }

    public static function kelasStatus(string $status): string
    {
        return match ($status) {
            'DRAFT' => 'pp-status-draft',
            'ORDERED' => 'pp-status-menunggu',
            'PARTIAL_RECEIVED' => 'pp-status-sebagian',
            'RECEIVED', 'CLOSED' => 'pp-status-sukses',
            'CANCELLED' => 'pp-status-gagal',
            default => 'pp-status-draft',
        };
    }

    public function bisaDiedit(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function bisaDibatalkan(): bool
    {
        return in_array($this->status, [self::DRAFT, self::DITERBITKAN], true) && !$this->penerimaan()->where('status', '!=', 'CANCELLED')->exists();
    }

    public function terlambat(): bool
    {
        return in_array($this->status, [self::DITERBITKAN, self::SEBAGIAN], true)
            && $this->estimasi_tiba && $this->estimasi_tiba->lt(today());
    }

    public function perusahaan()
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function poSebelumnya()
    {
        return $this->belongsTo(self::class, 'po_sebelumnya_id');
    }


    public function permintaanBarang()
    {
        return $this->belongsTo(PermintaanBarang::class, 'permintaan_barang_id');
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
        return $this->hasMany(PesananPembelianItem::class, 'pesanan_pembelian_id');
    }

    public function penerimaan()
    {
        return $this->hasMany(PenerimaanBarang::class, 'pesanan_pembelian_id');
    }

    public function faktur()
    {
        return $this->hasMany(FakturPembelian::class, 'pesanan_pembelian_id');
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
