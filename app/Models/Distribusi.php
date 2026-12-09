<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Distribusi extends Model
{
    protected $table = 'distribusi';

    public const DRAFT = 'DRAFT';
    public const DIKIRIM = 'DIKIRIM';
    public const DITERIMA = 'DITERIMA';
    public const DIBATALKAN = 'DIBATALKAN';

    public const LABEL = ['DRAFT' => 'Draft', 'DIKIRIM' => 'Dikirim', 'DITERIMA' => 'Diterima', 'DIBATALKAN' => 'Dibatalkan'];

    protected $fillable = [
        'nomor', 'permintaan_barang_id', 'gudang_id', 'cabang_tujuan_id', 'departemen_id', 'tanggal', 'status', 'dibuat_oleh',
        'dikirim_oleh', 'dikirim_at', 'dikonfirmasi_oleh', 'dikonfirmasi_at', 'catatan', 'catatan_konfirmasi', 'alasan_batal',
    ];

    protected $casts = ['tanggal' => 'date', 'dikirim_at' => 'datetime', 'dikonfirmasi_at' => 'datetime'];

    public static function labelStatus(string $s): string
    {
        return self::LABEL[$s] ?? $s;
    }

    public static function kelasStatus(string $s): string
    {
        return ['DRAFT' => 'pp-status-draft', 'DIKIRIM' => 'pp-status-menunggu', 'DITERIMA' => 'pp-status-sukses', 'DIBATALKAN' => 'pp-status-gagal'][$s] ?? 'pp-status-draft';
    }

    public function items() { return $this->hasMany(DistribusiItem::class, 'distribusi_id'); }
    public function permintaanBarang() { return $this->belongsTo(PermintaanBarang::class, 'permintaan_barang_id'); }
    public function gudang() { return $this->belongsTo(Cabang::class, 'gudang_id'); }
    public function tujuan() { return $this->belongsTo(Cabang::class, 'cabang_tujuan_id'); }
    public function departemen() { return $this->belongsTo(Departemen::class, 'departemen_id'); }
    public function pembuat() { return $this->belongsTo(User::class, 'dibuat_oleh'); }
    public function pengonfirmasi() { return $this->belongsTo(User::class, 'dikonfirmasi_oleh'); }
}
