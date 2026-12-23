<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Purchase Request (PR). Tabel `permintaan_barang` lama di-upgrade, bukan diganti.
 */
class PermintaanBarang extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_MENUNGGU_PREFIX = 'MENUNGGU_L';
    public const STATUS_DISETUJUI = 'DISETUJUI';
    public const STATUS_SEBAGIAN_PO = 'SEBAGIAN_PO';
    public const STATUS_SELESAI_PO = 'SELESAI_PO';
    public const STATUS_SELESAI = 'SELESAI';
    public const STATUS_DITOLAK = 'DITOLAK';
    public const STATUS_REVISI = 'REVISI';
    public const STATUS_DIBATALKAN = 'DIBATALKAN';

    public const JENIS_BARANG = ['INVENTORY' => 'Stok Bahan / Inventory', 'SUPPLIES' => 'Supplies'];

    public const PRIORITAS = ['NORMAL' => 'Normal', 'URGENT' => 'Urgent', 'KRITIS' => 'Kritis'];

    protected $table = 'permintaan_barang';

    protected $fillable = [
        'nomor_permintaan',
        'cabang_id',
        'perusahaan_id',
        'departemen_id',
        'kategori_budget_id',
        'jenis_barang',
        'tanggal_permintaan',
        'tanggal_dibutuhkan',
        'prioritas',
        'total_estimasi',
        'siklus_approval',
        'diajukan_at',
        'status',
        'dibuat_oleh',
        'catatan',
    ];

    protected $casts = [
        'tanggal_permintaan' => 'date',
        'tanggal_dibutuhkan' => 'date',
        'diajukan_at' => 'datetime',
        'total_estimasi' => 'decimal:2',
    ];

    public function cabang()
    {
        return $this->belongsTo(Cabang::class, 'cabang_id');
    }

    public function perusahaan()
    {
        return $this->belongsTo(Perusahaan::class, 'perusahaan_id');
    }

    public function departemen()
    {
        return $this->belongsTo(Departemen::class, 'departemen_id');
    }

    public function kategoriBudget()
    {
        return $this->belongsTo(KategoriBudget::class, 'kategori_budget_id');
    }

    public function items()
    {
        return $this->hasMany(PermintaanBarangItem::class, 'permintaan_barang_id');
    }

    public function pesananPembelian()
    {
        return $this->hasMany(PesananPembelian::class, 'permintaan_barang_id');
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function approvals()
    {
        return $this->hasMany(Approval::class, 'dokumen_id')->where('dokumen_type', $this->getTable());
    }

    public function lampiran()
    {
        return $this->hasMany(Lampiran::class, 'lampiranable_id')->where('lampiranable_type', $this->getTable());
    }

    public function auditLog()
    {
        return $this->hasMany(AuditLog::class, 'entitas_id')->where('entitas', $this->getTable());
    }

    public function sedangMenunggu(): bool
    {
        return str_starts_with((string) $this->status, self::STATUS_MENUNGGU_PREFIX);
    }

    public function bisaDiedit(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_REVISI], true);
    }

    public function bisaDibatalkan(): bool
    {
        return $this->bisaDiedit() || $this->sedangMenunggu() || $this->status === self::STATUS_DISETUJUI;
    }

    /** Total memakai qty yang sudah disetujui (bila ada) sehingga ikut berkurang jika approver mengurangi qty. */
    public function totalEfektif(): float
    {
        return (float) $this->items->sum(fn (PermintaanBarangItem $i) => $i->qtyEfektif() * (float) $i->harga_estimasi);
    }

    public function hitungTotalEstimasi(): float
    {
        return (float) $this->items->sum(fn (PermintaanBarangItem $i) => (float) $i->qty * (float) $i->harga_estimasi);
    }

    public static function labelStatus(string $status): string
    {
        if (str_starts_with($status, self::STATUS_MENUNGGU_PREFIX)) {
            return 'Menunggu Approval L' . substr($status, strlen(self::STATUS_MENUNGGU_PREFIX));
        }

        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_DISETUJUI => 'Disetujui',
            self::STATUS_SEBAGIAN_PO => 'Sebagian di-PO',
            self::STATUS_SELESAI_PO => 'Selesai di-PO',
            self::STATUS_SELESAI => 'Selesai',
            self::STATUS_DITOLAK => 'Ditolak',
            self::STATUS_REVISI => 'Revisi Diminta',
            self::STATUS_DIBATALKAN => 'Dibatalkan',
        ][$status] ?? $status;
    }

    /** Kelas warna status: abu (draft), kuning (menunggu), hijau (disetujui/selesai), biru (sebagian), merah (ditolak/batal). */
    public static function kelasStatus(string $status): string
    {
        if (str_starts_with($status, self::STATUS_MENUNGGU_PREFIX)) {
            return 'pp-status-menunggu';
        }

        return match ($status) {
            self::STATUS_DISETUJUI, self::STATUS_SELESAI_PO, self::STATUS_SELESAI => 'pp-status-sukses',
            self::STATUS_SEBAGIAN_PO => 'pp-status-sebagian',
            self::STATUS_DITOLAK, self::STATUS_DIBATALKAN => 'pp-status-gagal',
            self::STATUS_REVISI => 'pp-status-revisi',
            default => 'pp-status-draft',
        };
    }

    /**
     * Batasi PR yang boleh dilihat user:
     * - Super admin / izin read_all: semua.
     * - Lainnya: milik sendiri, PR di cabang yang diizinkan, atau PR yang menugaskan user sebagai approver.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin() || $user->hasPermission('procurement.pr.read_all')) {
            return $query;
        }

        $cabangIds = $user->cabang()->pluck('cabang.id')->all();

        return $query->where(function (Builder $w) use ($user, $cabangIds) {
            $w->where('dibuat_oleh', $user->id);

            if (!empty($cabangIds)) {
                $w->orWhereIn('cabang_id', $cabangIds);
            }

            $w->orWhereIn('id', Approval::query()
                ->where('dokumen_type', 'permintaan_barang')
                ->where(function ($a) use ($user) {
                    $a->where('approver_user_id', $user->id)
                        ->orWhere(function ($b) use ($user) {
                            $b->whereNull('approver_user_id')->where('role_id', $user->role_id);
                        });
                })
                ->select('dokumen_id'));
        });
    }
}
