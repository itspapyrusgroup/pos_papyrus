<?php

namespace App\Services\Procurement;

use App\Models\Approval;
use App\Models\AturanApproval;
use App\Models\AuditLog;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\Role;
use App\Models\User;
use App\Notifications\ProcurementNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Engine approval berjenjang untuk PR.
 *
 * Jalur ditentukan saat PR diajukan dan dibekukan (satu baris `approval` per level, per siklus).
 * Pengajuan ulang setelah revisi membuat siklus baru; riwayat siklus lama tetap tersimpan.
 */
class ApprovalService
{
    public const TIPE = 'permintaan_barang';

    /**
     * Jalur approval (satu aturan per level) untuk nominal tertentu.
     * Per level dipilih aturan paling spesifik (badan usaha + kategori > salah satu > umum).
     *
     * @return Collection<int, AturanApproval> terurut menurut level
     */
    public function jalur(float $total, ?int $perusahaanId, ?int $kategoriBudgetId, ?User $pengaju = null): Collection
    {
        $dasar = $this->jalurDasar($total, $perusahaanId, $kategoriBudgetId);
        if ($dasar->isEmpty() || !$this->perluApproverAwal($pengaju)) {
            return $dasar;
        }

        // PR dari SPV: Manager Area menyetujui lebih dulu (Level 1), lalu jenjang nominal dilanjutkan dan dinomori ulang.
        // Bila aturan Level 1 sudah Manager Area, tidak digandakan.
        $namaRole = (string) config('procurement.pr_approver_awal_role', 'Manager Area');
        $role = Role::query()->get(['id', 'nama'])->first(fn (Role $r) => self::normNama($r->nama) === self::normNama($namaRole));
        if ($role && (int) $dasar->first()->role_id === (int) $role->id && !$dasar->first()->user_id) {
            return $dasar;
        }
        $awal = new AturanApproval(['role_id' => $role?->id, 'min_nominal' => 0]);
        $awal->setRelation('role', $role ?? new Role(['nama' => $namaRole]));

        return collect([$awal])->merge($dasar)->values()->each(fn (AturanApproval $a, int $i) => $a->level = $i + 1);
    }

    private function jalurDasar(float $total, ?int $perusahaanId, ?int $kategoriBudgetId): Collection
    {
        $nilai = number_format($total, 2, '.', '');

        return AturanApproval::query()
            ->with(['role', 'user'])
            ->where('status', true)
            ->where('min_nominal', '<=', $nilai)
            ->where(fn ($q) => $q->whereNull('max_nominal')->orWhere('max_nominal', '>', $nilai))
            ->where(fn ($q) => $q->whereNull('perusahaan_id')->orWhere('perusahaan_id', $perusahaanId))
            ->where(fn ($q) => $q->whereNull('kategori_budget_id')->orWhere('kategori_budget_id', $kategoriBudgetId))
            ->get()
            ->groupBy('level')
            ->map(fn (Collection $perLevel) => $perLevel->sortByDesc(fn (AturanApproval $a) => $a->spesifisitas())->first())
            ->sortKeys()
            ->values();
    }

    public static function normNama(?string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $s));
    }

    /** PR dari role SPV (config procurement.pr_spv_roles) harus disetujui Manager Area lebih dulu. */
    public function perluApproverAwal(?User $pengaju): bool
    {
        if (!$pengaju || $pengaju->isSuperAdmin()) {
            return false;
        }

        return in_array(self::normNama($pengaju->role?->nama), array_map([self::class, 'normNama'], (array) config('procurement.pr_spv_roles', [])), true);
    }

    /** Ringkasan jalur untuk ditampilkan di form PR, mis. "Hingga Level 2 — Supervisor → Manager Purchasing". */
    public function ringkasJalur(Collection $jalur): string
    {
        if ($jalur->isEmpty()) {
            return 'Belum ada aturan approval untuk nilai ini.';
        }

        return 'Hingga Level ' . $jalur->last()->level . ' — '
            . $jalur->map(fn (AturanApproval $a) => $a->labelApprover())->implode(' → ');
    }

    /** Pesan yang menjelaskan mengapa tidak ada aturan yang cocok, supaya admin tahu apa yang harus diperbaiki. */
    private function pesanJalurKosong(PermintaanBarang $pr, float $total): string
    {
        $aktif = AturanApproval::query()->where('status', true)->count();
        $rupiah = 'Rp ' . number_format($total, 0, ',', '.');
        if ($aktif === 0) {
            return 'Belum ada aturan approval yang aktif. Tambahkan di Pengaturan → Aturan Approval.';
        }

        $perusahaan = $pr->perusahaan?->nama ?? '-';
        $kategori = $pr->kategoriBudget?->nama ?? '-';

        return "Tidak ada aturan approval aktif yang cocok untuk PR ini (nilai {$rupiah}, badan usaha {$perusahaan}, kategori {$kategori}). "
            . 'Periksa bahwa aturan Level 1 berstatus aktif, rentang nominalnya mencakup nilai ini, dan badan usaha/kategorinya kosong (semua) atau sama dengan PR.';
    }

    public function __construct(private BudgetService $budget)
    {
    }

    public function ajukan(PermintaanBarang $pr, User $user): PermintaanBarang
    {
        return DB::transaction(function () use ($pr, $user) {
            $pr = PermintaanBarang::query()->lockForUpdate()->findOrFail($pr->id);
            $pr->load('items');

            if (!$pr->bisaDiedit()) {
                throw $this->galat('Hanya PR berstatus Draft atau Revisi yang dapat diajukan.');
            }
            if ($pr->items->isEmpty()) {
                throw $this->galat('PR belum memiliki item barang.');
            }
            foreach ($pr->items as $item) {
                if ($item->is_item_baru && !$item->produk_id && trim((string) $item->nama_bebas) === '') {
                    throw $this->galat('Ada item tanpa nama barang.');
                }
            }

            $total = $pr->hitungTotalEstimasi();
            $this->budget->tegakkan($this->budget->cekPr($pr, $total), $pr, 'PR ' . $pr->nomor_permintaan, $user);
            $jalur = $this->jalur($total, $pr->perusahaan_id, $pr->kategori_budget_id, User::query()->with('role')->find($pr->dibuat_oleh) ?? $user);
            if ($jalur->isEmpty()) {
                throw $this->galat($this->pesanJalurKosong($pr, $total));
            }

            $sebelum = ['status' => $pr->status, 'total' => (float) $pr->total_estimasi];
            $siklus = (int) $pr->siklus_approval + 1;

            // Bila pengaju sendiri adalah approver untuk seluruh level jalur (mis. Manager Area
            // mengajukan PR dengan nominal masih dalam level kewenangannya), setujui otomatis.
            if ($this->semuaLevelDikerjakanPengaju($jalur, $pr, $user)) {
                return $this->setujuiOtomatis($pr, $user, $jalur, $sebelum, $siklus, $total);
            }

            foreach ($jalur as $aturan) {
                if ($this->kandidat($aturan->role_id, $aturan->user_id, $pr)->isEmpty()) {
                    throw $this->galat("Belum ada approver Level {$aturan->level} ({$aturan->labelApprover()}) untuk cabang PR ini.");
                }
            }

            foreach ($jalur as $indeks => $aturan) {
                Approval::query()->create([
                    'dokumen_type' => self::TIPE,
                    'dokumen_id' => $pr->id,
                    'siklus' => $siklus,
                    'level' => $aturan->level,
                    'aturan_approval_id' => $aturan->id,
                    'role_id' => $aturan->role_id,
                    'approver_user_id' => $aturan->user_id,
                    'status' => $indeks === 0 ? Approval::MENUNGGU : Approval::ANTRI,
                ]);
            }

            $pr->update([
                'status' => PermintaanBarang::STATUS_MENUNGGU_PREFIX . $jalur->first()->level,
                'total_estimasi' => $total,
                'siklus_approval' => $siklus,
                'diajukan_at' => now(),
            ]);

            AuditLog::catat($pr, 'ajukan', $sebelum, [
                'status' => $pr->status,
                'total' => $total,
                'jalur' => $jalur->map(fn ($a) => 'L' . $a->level . ':' . $a->labelApprover())->all(),
            ], null, $user);

            $this->beritahuApprover($pr, $jalur->first()->level);

            return $pr->refresh();
        });
    }

    private function semuaLevelDikerjakanPengaju(Collection $jalur, PermintaanBarang $pr, User $user): bool
    {
        if ($jalur->isEmpty() || !$this->punyaAksesCabang($user, (int) $pr->cabang_id)) {
            return false;
        }

        return $jalur->every(fn (AturanApproval $aturan) => $this->cocokSebagaiApprover($aturan, $user));
    }

    private function cocokSebagaiApprover(AturanApproval $aturan, User $user): bool
    {
        if (!$user->isSuperAdmin() && !$user->hasPermission('procurement.approval.approve')) {
            return false;
        }
        if ($aturan->user_id) {
            return $user->isSuperAdmin() || (int) $aturan->user_id === (int) $user->id;
        }
        if (!$aturan->role_id) {
            return false;
        }

        return (int) $aturan->role_id === (int) $user->role_id || $user->isSuperAdmin();
    }

    private function setujuiOtomatis(
        PermintaanBarang $pr,
        User $user,
        Collection $jalur,
        array $sebelum,
        int $siklus,
        float $total
    ): PermintaanBarang {
        $catatan = 'Disetujui otomatis karena pengaju adalah approver untuk level ini.';

        foreach ($jalur as $aturan) {
            Approval::query()->create([
                'dokumen_type' => self::TIPE,
                'dokumen_id' => $pr->id,
                'siklus' => $siklus,
                'level' => $aturan->level,
                'aturan_approval_id' => $aturan->id,
                'role_id' => $aturan->role_id,
                'approver_user_id' => $aturan->user_id,
                'status' => Approval::DISETUJUI,
                'approver_id' => $user->id,
                'komentar' => $catatan,
                'acted_at' => now(),
            ]);
        }

        $pr->load('items');
        foreach ($pr->items as $item) {
            $item->update(['qty_disetujui' => $item->qtyEfektif()]);
        }

        $pr->update([
            'status' => PermintaanBarang::STATUS_DISETUJUI,
            'total_estimasi' => $total,
            'siklus_approval' => $siklus,
            'diajukan_at' => now(),
        ]);

        AuditLog::catat($pr, 'ajukan', $sebelum, [
            'status' => $pr->status,
            'total' => $total,
            'jalur' => $jalur->map(fn ($a) => 'L' . $a->level . ':' . $a->labelApprover())->all(),
            'otomatis' => true,
        ], $catatan, $user);
        AuditLog::catat($pr, 'setujui', null, [
            'status' => $pr->status,
            'level' => $jalur->pluck('level')->implode(','),
            'otomatis' => true,
        ], $catatan, $user);

        $this->beritahuPemohon($pr, 'PR disetujui', "{$pr->nomor_permintaan} disetujui otomatis karena Anda approver untuk level ini.");

        return $pr->refresh();
    }

    /**
     * @param array<int,float|string> $qtyBaru   item_id => qty baru (hanya boleh dikurangi)
     * @param array<int,string>       $catatanItem item_id => catatan
     */
    public function setujui(PermintaanBarang $pr, User $user, ?string $komentar = null, array $qtyBaru = [], array $catatanItem = []): PermintaanBarang
    {
        return DB::transaction(function () use ($pr, $user, $komentar, $qtyBaru, $catatanItem) {
            [$pr, $aktif] = $this->muatTugas($pr, $user);

            $sebelum = $this->fotoItem($pr);
            $this->terapkanPenguranganQty($pr, $qtyBaru, $catatanItem);
            $pr->load('items');
            $sesudah = $this->fotoItem($pr);

            $aktif->update([
                'status' => Approval::DISETUJUI,
                'approver_id' => $user->id,
                'komentar' => $komentar,
                'acted_at' => now(),
            ]);

            $berikut = Approval::query()
                ->where('dokumen_type', self::TIPE)->where('dokumen_id', $pr->id)
                ->where('siklus', $pr->siklus_approval)->where('status', Approval::ANTRI)
                ->orderBy('level')->first();

            if ($berikut) {
                $berikut->update(['status' => Approval::MENUNGGU]);
                $pr->update(['status' => PermintaanBarang::STATUS_MENUNGGU_PREFIX . $berikut->level]);
                $this->beritahuApprover($pr, $berikut->level);
            } else {
                foreach ($pr->items as $item) {
                    $item->update(['qty_disetujui' => $item->qtyEfektif()]);
                }
                $pr->update(['status' => PermintaanBarang::STATUS_DISETUJUI]);
                $this->beritahuPemohon($pr, 'PR disetujui', "{$pr->nomor_permintaan} telah disetujui sepenuhnya.");
            }

            AuditLog::catat($pr, 'setujui', ['item' => $sebelum], [
                'status' => $pr->status,
                'level' => $aktif->level,
                'item' => $sesudah,
            ], $komentar, $user);

            return $pr->refresh();
        });
    }

    public function tolak(PermintaanBarang $pr, User $user, string $komentar): PermintaanBarang
    {
        return $this->akhiri($pr, $user, $komentar, Approval::DITOLAK, PermintaanBarang::STATUS_DITOLAK, 'tolak', 'PR ditolak');
    }

    public function mintaRevisi(PermintaanBarang $pr, User $user, string $komentar): PermintaanBarang
    {
        return $this->akhiri($pr, $user, $komentar, Approval::REVISI, PermintaanBarang::STATUS_REVISI, 'minta_revisi', 'PR perlu revisi');
    }

    public function batalkan(PermintaanBarang $pr, User $user, ?string $alasan = null): PermintaanBarang
    {
        return DB::transaction(function () use ($pr, $user, $alasan) {
            $pr = PermintaanBarang::query()->lockForUpdate()->findOrFail($pr->id);
            if (!$pr->bisaDibatalkan()) {
                throw $this->galat('PR dengan status ini tidak dapat dibatalkan.');
            }

            $sebelum = ['status' => $pr->status];
            $this->tutupSisaApproval($pr, Approval::DIBATALKAN);
            $pr->update(['status' => PermintaanBarang::STATUS_DIBATALKAN]);

            AuditLog::catat($pr, 'batalkan', $sebelum, ['status' => $pr->status], $alasan, $user);

            return $pr->refresh();
        });
    }

    /** Tutup PR yang sudah (sebagian) di-PO: sisa qty dilepas dari budget dan antrean PO. */
    public function tutup(PermintaanBarang $pr, User $user, string $alasan): PermintaanBarang
    {
        return DB::transaction(function () use ($pr, $user, $alasan) {
            $pr = PermintaanBarang::query()->lockForUpdate()->findOrFail($pr->id);
            if (!in_array($pr->status, [PermintaanBarang::STATUS_SEBAGIAN_PO, PermintaanBarang::STATUS_SELESAI_PO], true)) {
                throw $this->galat('Hanya PR berstatus Sebagian di-PO atau Selesai di-PO yang dapat ditutup.');
            }

            $sebelum = ['status' => $pr->status];
            $pr->update(['status' => PermintaanBarang::STATUS_SELESAI]);
            AuditLog::catat($pr, 'tutup', $sebelum, ['status' => $pr->status], $alasan, $user);

            return $pr->refresh();
        });
    }

    /** Approval aktif yang boleh dikerjakan user ini, atau null. */
    public function tugasUntuk(PermintaanBarang $pr, User $user): ?Approval
    {
        if (!$pr->sedangMenunggu()) {
            return null;
        }

        $aktif = Approval::query()
            ->where('dokumen_type', self::TIPE)->where('dokumen_id', $pr->id)
            ->where('siklus', $pr->siklus_approval)->where('status', Approval::MENUNGGU)
            ->first();

        if (!$aktif) {
            return null;
        }

        return $this->bolehMengerjakan($aktif, $pr, $user) ? $aktif : null;
    }

    /** @return Collection<int, PermintaanBarang> PR yang sedang menunggu tindakan user ini. */
    public function inbox(User $user): Collection
    {
        $tugas = Approval::query()
            ->where('dokumen_type', self::TIPE)
            ->where('status', Approval::MENUNGGU);

        if (!$user->isSuperAdmin()) {
            $tugas->where(function ($q) use ($user) {
                $q->where('approver_user_id', $user->id)
                    ->orWhere(fn ($b) => $b->whereNull('approver_user_id')->where('role_id', $user->role_id));
            });
        }

        return PermintaanBarang::query()
            ->with(['cabang', 'pembuat', 'perusahaan', 'items'])
            ->whereIn('id', $tugas->select('dokumen_id'))
            ->orderBy('diajukan_at')
            ->get()
            ->filter(fn (PermintaanBarang $pr) => $this->tugasUntuk($pr, $user) !== null)
            ->values();
    }

    /** Jumlah PR yang menunggu tindakan user — tanpa memuat relasi (untuk badge navigasi). */
    public function inboxCount(User $user): int
    {
        if (!$user->hasPermission('procurement.approval.approve')) {
            return 0;
        }

        $query = PermintaanBarang::query()
            ->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%')
            ->whereExists(function ($sub) use ($user) {
                $sub->select(DB::raw(1))->from('approval')
                    ->whereColumn('approval.dokumen_id', 'permintaan_barang.id')
                    ->where('approval.dokumen_type', self::TIPE)
                    ->whereColumn('approval.siklus', 'permintaan_barang.siklus_approval')
                    ->where('approval.status', Approval::MENUNGGU);
                if (!$user->isSuperAdmin()) {
                    $sub->where(function ($w) use ($user) {
                        $w->where('approval.approver_user_id', $user->id)
                            ->orWhere(fn ($b) => $b->whereNull('approval.approver_user_id')->where('approval.role_id', $user->role_id));
                    });
                }
            });

        if (!$user->isSuperAdmin()) {
            $query->where('dibuat_oleh', '!=', $user->id);
            $cabangIds = $user->cabang()->pluck('cabang.id')->map(fn ($id) => (int) $id)->all();
            if (!empty($cabangIds)) {
                $query->whereIn('cabang_id', $cabangIds);
            }
        }

        return $query->count();
    }

    public function bolehMengerjakan(Approval $approval, PermintaanBarang $pr, User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (!$user->hasPermission('procurement.approval.approve')) {
            return false;
        }
        // Pemohon tidak boleh menyetujui PR miliknya sendiri.
        if ((int) $pr->dibuat_oleh === (int) $user->id) {
            return false;
        }
        if ($approval->approver_user_id) {
            return (int) $approval->approver_user_id === (int) $user->id;
        }
        if ((int) $approval->role_id !== (int) $user->role_id) {
            return false;
        }

        return $this->punyaAksesCabang($user, (int) $pr->cabang_id);
    }

    /** @return Collection<int, User> user yang berhak mengerjakan satu level (tanpa pemohon). */
    public function kandidat(?int $roleId, ?int $userId, PermintaanBarang $pr): Collection
    {
        return User::query()
            ->with('role')
            ->where('status', true)
            ->where(function ($q) use ($roleId, $userId) {
                $q->where('role_id', 1);
                if ($userId) {
                    $q->orWhere('id', $userId);
                } elseif ($roleId) {
                    $q->orWhere('role_id', $roleId);
                }
            })
            ->get()
            ->filter(function (User $u) use ($roleId, $userId, $pr) {
                if ($u->isSuperAdmin()) {
                    return true;
                }
                if ((int) $u->id === (int) $pr->dibuat_oleh) {
                    return false;
                }
                if (!$u->hasPermission('procurement.approval.approve')) {
                    return false;
                }
                if ($userId) {
                    return (int) $u->id === (int) $userId;
                }

                return (int) $u->role_id === (int) $roleId && $this->punyaAksesCabang($u, (int) $pr->cabang_id);
            })
            ->values();
    }

    private function akhiri(PermintaanBarang $pr, User $user, string $komentar, string $statusApproval, string $statusPr, string $aksi, string $judul): PermintaanBarang
    {
        if (trim($komentar) === '') {
            throw $this->galat('Alasan / komentar wajib diisi.');
        }

        return DB::transaction(function () use ($pr, $user, $komentar, $statusApproval, $statusPr, $aksi, $judul) {
            [$pr, $aktif] = $this->muatTugas($pr, $user);

            $aktif->update([
                'status' => $statusApproval,
                'approver_id' => $user->id,
                'komentar' => $komentar,
                'acted_at' => now(),
            ]);
            $this->tutupSisaApproval($pr, Approval::DIBATALKAN);

            $sebelum = ['status' => $pr->status];
            $pr->update(['status' => $statusPr]);

            AuditLog::catat($pr, $aksi, $sebelum, ['status' => $pr->status, 'level' => $aktif->level], $komentar, $user);
            $this->beritahuPemohon($pr, $judul, "{$pr->nomor_permintaan}: {$komentar}");

            return $pr->refresh();
        });
    }

    /** @return array{0: PermintaanBarang, 1: Approval} */
    private function muatTugas(PermintaanBarang $pr, User $user): array
    {
        $pr = PermintaanBarang::query()->lockForUpdate()->findOrFail($pr->id);
        $aktif = $this->tugasUntuk($pr, $user);

        if (!$aktif) {
            throw $this->galat('PR ini tidak sedang menunggu persetujuan Anda.');
        }

        return [$pr, $aktif];
    }

    /** Approver hanya boleh mengurangi qty (tidak menambah), dan wajib memberi catatan bila mengurangi. */
    private function terapkanPenguranganQty(PermintaanBarang $pr, array $qtyBaru, array $catatanItem): void
    {
        $pr->loadMissing('items');
        $adaYangBerlaku = false;

        foreach ($pr->items as $item) {
            $efektif = $item->qtyEfektif();
            $baru = array_key_exists($item->id, $qtyBaru) && $qtyBaru[$item->id] !== '' && $qtyBaru[$item->id] !== null
                ? round((float) $qtyBaru[$item->id], 2)
                : $efektif;

            if ($baru < 0) {
                throw $this->galat("Qty {$item->namaTampil()} tidak boleh negatif.");
            }
            if ($baru > $efektif) {
                throw $this->galat("Qty {$item->namaTampil()} tidak boleh ditambah (maksimal {$efektif}).");
            }

            if ($baru < $efektif) {
                $catatan = trim((string) ($catatanItem[$item->id] ?? ''));
                if ($catatan === '') {
                    throw $this->galat("Beri catatan untuk pengurangan qty {$item->namaTampil()}.");
                }
                $item->update(['qty_disetujui' => $baru, 'catatan_approver' => $catatan]);
            }

            if ($baru > 0) {
                $adaYangBerlaku = true;
            }
        }

        if (!$adaYangBerlaku) {
            throw $this->galat('Semua qty menjadi 0. Gunakan aksi Tolak untuk menolak PR.');
        }
    }

    private function tutupSisaApproval(PermintaanBarang $pr, string $status): void
    {
        Approval::query()
            ->where('dokumen_type', self::TIPE)->where('dokumen_id', $pr->id)
            ->where('siklus', $pr->siklus_approval)
            ->whereIn('status', [Approval::ANTRI, Approval::MENUNGGU])
            ->update(['status' => $status, 'updated_at' => now()]);
    }

    private function fotoItem(PermintaanBarang $pr): array
    {
        $pr->loadMissing('items');

        return $pr->items->mapWithKeys(fn (PermintaanBarangItem $i) => [
            $i->id => ['qty' => (float) $i->qty, 'qty_disetujui' => $i->qty_disetujui === null ? null : (float) $i->qty_disetujui],
        ])->all();
    }

    private function beritahuApprover(PermintaanBarang $pr, int $level): void
    {
        $aktif = Approval::query()
            ->where('dokumen_type', self::TIPE)->where('dokumen_id', $pr->id)
            ->where('siklus', $pr->siklus_approval)->where('level', $level)->first();
        if (!$aktif) {
            return;
        }

        $penerima = $this->kandidat($aktif->role_id, $aktif->approver_user_id, $pr);
        if ($penerima->isEmpty()) {
            return;
        }

        Notification::send($penerima, new ProcurementNotification(
            'PR menunggu persetujuan Anda',
            "{$pr->nomor_permintaan} (Level {$level})",
            route('procurement.pr.show', $pr->id),
            $pr->id,
        ));
    }

    private function beritahuPemohon(PermintaanBarang $pr, string $judul, string $pesan): void
    {
        $pemohon = User::query()->find($pr->dibuat_oleh);
        if ($pemohon) {
            $pemohon->notify(new ProcurementNotification($judul, $pesan, route('procurement.pr.show', $pr->id), $pr->id));
        }
    }

    private function punyaAksesCabang(User $user, int $cabangId): bool
    {
        $ids = $user->cabang()->pluck('cabang.id')->map(fn ($id) => (int) $id)->all();

        return empty($ids) || in_array($cabangId, $ids, true);
    }

    private function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['approval' => [$pesan]]);
    }
}
