<?php

namespace App\Services\Procurement;

use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\PermintaanBarang;
use App\Models\PesananPembelian;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pagu, realisasi, dan pengecekan budget.
 *
 * - Pagu: tabel `budget` (periode × badan usaha × kategori, opsional cabang).
 * - Komitmen: PO yang sudah diterbitkan (tidak termasuk draft/batal), per bulan tanggal PO, kategori dari PR asal.
 * - Aktual: barang yang sudah diterima via GR (qty lolos QC × harga PO), per bulan tanggal terima.
 * - Kombinasi tanpa pagu dianggap tidak dibatasi (tidak ada pengecekan).
 */
class BudgetService
{
    private const STATUS_KOMITMEN = ['ORDERED', 'PARTIAL_RECEIVED', 'RECEIVED', 'CLOSED'];

    public function mode(): string
    {
        return config('procurement.budget_mode') === 'block' ? 'block' : 'warn';
    }

    public static function periode(?\DateTimeInterface $tanggal = null): string
    {
        return ($tanggal ?? now())->format('Y-m');
    }

    /** Total pagu; null bila tidak ada baris pagu yang cocok. */
    public function pagu(string $periode, ?int $perusahaanId, ?int $kategoriId, ?int $cabangId = null): ?float
    {
        if (!$perusahaanId || !$kategoriId) {
            return null;
        }
        $baris = Budget::query()->where(['periode' => $periode, 'perusahaan_id' => $perusahaanId, 'kategori_budget_id' => $kategoriId])
            ->when($cabangId, fn ($q) => $q->where(fn ($w) => $w->whereNull('cabang_id')->orWhere('cabang_id', $cabangId)),
                fn ($q) => $q->whereNull('cabang_id'))
            ->get();

        return $baris->isEmpty() ? null : (float) $baris->sum('nominal');
    }

    private function filterPeriode($q, string $kolom, string $periode)
    {
        [$y, $m] = array_map('intval', explode('-', $periode));

        return $q->whereYear($kolom, $y)->whereMonth($kolom, $m);
    }

    /** Komitmen (PO terbit) per kategori. @return array<int|string,float> kategori_id (0 = tanpa kategori) => total */
    public function komitmenPerKategori(string $periode, ?int $perusahaanId = null, ?array $cabangIds = null, ?int $kecualiPoId = null): array
    {
        $q = DB::table('pesanan_pembelian_item as i')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->leftJoin('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
            ->leftJoin('permintaan_barang as pr', 'pr.id', '=', 'pi.permintaan_barang_id')
            ->whereIn('p.status', self::STATUS_KOMITMEN)
            ->when($perusahaanId, fn ($w) => $w->where('p.perusahaan_id', $perusahaanId))
            ->when($cabangIds !== null, fn ($w) => $w->whereIn('p.cabang_id', $cabangIds))
            ->when($kecualiPoId, fn ($w) => $w->where('p.id', '!=', $kecualiPoId));
        $this->filterPeriode($q, 'p.tanggal_po', $periode);

        // Nilai komitmen mengikuti grand_total PO (diskon header, PPN, ongkir, biaya lain)
        // dialokasikan proporsional terhadap subtotal baris per kategori.
        return $q->groupBy('pr.kategori_budget_id')->selectRaw(
            'COALESCE(pr.kategori_budget_id, 0) as kid, '
            . 'SUM(i.subtotal * CASE WHEN p.subtotal > 0 THEN p.grand_total / p.subtotal ELSE 1 END) as total'
        )->pluck('total', 'kid')->map(fn ($v) => (float) $v)->all();
    }

    /** Aktual (GR posted) per kategori, dinilai dengan harga PO setelah diskon baris. */
    public function aktualPerKategori(string $periode, ?int $perusahaanId = null, ?array $cabangIds = null): array
    {
        $q = DB::table('penerimaan_barang_item as g')
            ->join('penerimaan_barang as h', 'h.id', '=', 'g.penerimaan_barang_id')
            ->join('pesanan_pembelian_item as i', 'i.id', '=', 'g.pesanan_pembelian_item_id')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->leftJoin('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
            ->leftJoin('permintaan_barang as pr', 'pr.id', '=', 'pi.permintaan_barang_id')
            ->where('h.status', 'POSTED')
            ->when($perusahaanId, fn ($w) => $w->where('p.perusahaan_id', $perusahaanId))
            ->when($cabangIds !== null, fn ($w) => $w->whereIn('h.cabang_id', $cabangIds));
        $this->filterPeriode($q, 'h.tanggal_penerimaan', $periode);

        return $q->groupBy('pr.kategori_budget_id')
            ->selectRaw(
                'COALESCE(pr.kategori_budget_id, 0) as kid, SUM((g.qty_terima - COALESCE((SELECT SUM(ri.qty) '
                . 'FROM retur_pembelian_item ri JOIN retur_pembelian r2 ON r2.id = ri.retur_pembelian_id '
                . 'WHERE ri.penerimaan_barang_item_id = g.id AND r2.dibatalkan_at IS NULL),0)) '
                . '* (i.subtotal / NULLIF(i.qty, 0))) as total'
            )->pluck('total', 'kid')->map(fn ($v) => (float) $v)->all();
    }

    /** Nilai PR yang masih berjalan (belum jadi komitmen PO): sisa qty efektif × harga estimasi, per kategori. */
    public function prTerbukaPerKategori(string $periode, ?int $perusahaanId = null, ?int $kecualiPrId = null, ?array $cabangIds = null): array
    {
        $q = DB::table('permintaan_barang_item as pi')
            ->join('permintaan_barang as pr', 'pr.id', '=', 'pi.permintaan_barang_id')
            ->where(function ($w) {
                $w->where('pr.status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%')
                    ->orWhereIn('pr.status', [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO]);
            })
            ->when($perusahaanId, fn ($w) => $w->where('pr.perusahaan_id', $perusahaanId))
            ->when($cabangIds !== null, fn ($w) => $w->whereIn('pr.cabang_id', $cabangIds))
            ->when($kecualiPrId, fn ($w) => $w->where('pr.id', '!=', $kecualiPrId));
        $this->filterPeriode($q, 'pr.tanggal_permintaan', $periode);

        return $q->groupBy('pr.kategori_budget_id')
            ->selectRaw(
                'COALESCE(pr.kategori_budget_id, 0) as kid, SUM(CASE WHEN COALESCE(pi.qty_disetujui, pi.qty) - COALESCE(pi.qty_po, 0) > 0 '
                . 'THEN (COALESCE(pi.qty_disetujui, pi.qty) - COALESCE(pi.qty_po, 0)) * COALESCE(pi.harga_estimasi, 0) ELSE 0 END) as total'
            )->pluck('total', 'kid')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * Ringkasan per kategori untuk dashboard & halaman budget.
     *
     * @return array<int,array{kategori_id:int,nama:string,pagu:?float,komitmen:float,aktual:float,sisa:?float,persen:?float}>
     */
    public function ringkasan(string $periode, ?int $perusahaanId = null, ?array $cabangIds = null): array
    {
        $komitmen = $this->komitmenPerKategori($periode, $perusahaanId, $cabangIds);
        $aktual = $this->aktualPerKategori($periode, $perusahaanId, $cabangIds);
        $pagu = Budget::query()->where('periode', $periode)
            ->when($perusahaanId, fn ($q) => $q->where('perusahaan_id', $perusahaanId))
            ->when(is_array($cabangIds), function ($q) use ($cabangIds) {
                if (count($cabangIds) > 0) {
                    $q->where(fn ($w) => $w->whereNull('cabang_id')->orWhereIn('cabang_id', $cabangIds));
                } else {
                    $q->whereNull('cabang_id');
                }
            })
            ->groupBy('kategori_budget_id')->selectRaw('kategori_budget_id, SUM(nominal) as total')->pluck('total', 'kategori_budget_id');

        $nama = DB::table('kategori_budget')->pluck('nama', 'id');
        $ids = collect(array_keys($komitmen))->merge(array_keys($aktual))->merge($pagu->keys())->unique()->values();

        return $ids->map(function ($id) use ($komitmen, $aktual, $pagu, $nama) {
            $p = $pagu->has($id) ? (float) $pagu[$id] : null;
            $k = (float) ($komitmen[$id] ?? 0);

            return [
                'kategori_id' => (int) $id,
                'nama' => $id ? ($nama[$id] ?? '#' . $id) : 'Tanpa kategori',
                'pagu' => $p,
                'komitmen' => $k,
                'aktual' => (float) ($aktual[$id] ?? 0),
                'sisa' => $p === null ? null : $p - $k,
                'persen' => $p ? round($k / $p * 100, 1) : null,
            ];
        })->sortByDesc('komitmen')->values()->all();
    }

    /**
     * Pengecekan PR saat diajukan: pagu − (komitmen PO + PR lain yang masih berjalan) − nilai PR ini.
     *
     * @return array{ada_pagu:bool,pagu:?float,terpakai:float,nilai:float,sisa:?float,lewat:bool,periode:string}
     */
    public function cekPr(PermintaanBarang $pr, ?float $nilai = null): array
    {
        return $this->cekRencana(
            $pr->perusahaan_id, (int) $pr->kategori_budget_id, $pr->cabang_id,
            $nilai ?? (float) $pr->totalEfektif(), $pr->tanggal_permintaan ?? now(), $pr->id
        );
    }

    /** Pengecekan untuk PR yang belum disimpan (pratinjau di form). */
    public function cekRencana(?int $perusahaanId, int $kategoriId, ?int $cabangId, float $nilai, $tanggal = null, ?int $kecualiPrId = null): array
    {
        $periode = self::periode($tanggal ?? now());
        $pagu = $kategoriId > 0 ? $this->pagu($periode, $perusahaanId, $kategoriId, $cabangId) : null;
        if ($pagu === null) {
            return $this->hasil(null, 0.0, $nilai, $periode);
        }
        $cabangIds = $cabangId ? [$cabangId] : null;
        $terpakai = ($this->komitmenPerKategori($periode, $perusahaanId, $cabangIds)[$kategoriId] ?? 0)
            + ($this->prTerbukaPerKategori($periode, $perusahaanId, $kecualiPrId, $cabangIds)[$kategoriId] ?? 0);

        return $this->hasil($pagu, (float) $terpakai, $nilai, $periode);
    }

    /** Pengecekan PO saat diterbitkan: pagu − komitmen PO lain − nilai PO ini (per kategori baris PR). */
    public function cekPo(PesananPembelian $po): array
    {
        $periode = self::periode($po->tanggal_po ?? now());
        $hasil = ['ada_pagu' => false, 'pagu' => null, 'terpakai' => 0.0, 'nilai' => 0.0, 'sisa' => null, 'lewat' => false, 'periode' => $periode, 'rincian' => []];
        if (!Budget::query()->where(['periode' => $periode, 'perusahaan_id' => $po->perusahaan_id])->exists()) {
            return $hasil;
        }
        $perKategori = DB::table('pesanan_pembelian_item as i')
            ->leftJoin('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
            ->leftJoin('permintaan_barang as pr', 'pr.id', '=', 'pi.permintaan_barang_id')
            ->where('i.pesanan_pembelian_id', $po->id)->groupBy('pr.kategori_budget_id')
            ->selectRaw('COALESCE(pr.kategori_budget_id, 0) as kid, SUM(i.subtotal) as total')->pluck('total', 'kid');

        $subtotalPo = (float) $perKategori->sum();
        $grandPo = (float) $po->grand_total;
        if ($grandPo <= 0 && $subtotalPo > 0) {
            $grandPo = $subtotalPo;
        }
        $faktor = ($subtotalPo > 0 && $grandPo > 0) ? $grandPo / $subtotalPo : 1.0;
        $cabangIds = $po->cabang_id ? [(int) $po->cabang_id] : null;
        $komitmen = $this->komitmenPerKategori($periode, $po->perusahaan_id, $cabangIds, $po->id);
        foreach ($perKategori as $kid => $total) {
            $nilai = round((float) $total * $faktor, 2);
            $baris = $this->hasil($this->pagu($periode, $po->perusahaan_id, (int) $kid, $po->cabang_id), (float) ($komitmen[$kid] ?? 0), $nilai, $periode);
            if ($baris['ada_pagu']) {
                $hasil['ada_pagu'] = true;
                $hasil['rincian'][] = $baris + ['kategori_id' => (int) $kid];
                $hasil['lewat'] = $hasil['lewat'] || $baris['lewat'];
            }
        }

        return $hasil;
    }

    private function hasil(?float $pagu, float $terpakai, float $nilai, string $periode): array
    {
        $sisa = $pagu === null ? null : $pagu - $terpakai - $nilai;

        return [
            'ada_pagu' => $pagu !== null, 'pagu' => $pagu, 'terpakai' => $terpakai, 'nilai' => $nilai,
            'sisa' => $sisa, 'lewat' => $sisa !== null && $sisa < -0.005, 'periode' => $periode,
        ];
    }

    /**
     * Terapkan mode budget. Mode 'warn': lolos, dicatat di audit. Mode 'block': ditolak kecuali user berizin override.
     * Mengembalikan pesan peringatan (atau null bila tidak melewati pagu).
     */
    public function tegakkan(array $cek, object $dokumen, string $konteks, User $user): ?string
    {
        if (!$cek['lewat']) {
            return null;
        }
        $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $pesan = $konteks . ' melewati pagu budget periode ' . $cek['periode'] . ': kekurangan ' . $rp(abs($cek['sisa'])) . ' dari pagu ' . $rp($cek['pagu']) . '.';

        if ($this->mode() === 'block') {
            if (!$user->hasPermission('procurement.budget.override')) {
                throw ValidationException::withMessages(['budget' => $pesan . ' Hubungi Owner atau ubah pagu.']);
            }
            AuditLog::catat($dokumen, 'lewati_budget', null, ['pesan' => $pesan], null, $user);
            $pesan .= ' (dilewati dengan izin override)';
        } else {
            AuditLog::catat($dokumen, 'peringatan_budget', null, ['pesan' => $pesan], null, $user);
        }

        // Tampilkan sebagai peringatan di halaman berikutnya.
        if (app()->bound('session.store')) {
            session()->flash('warning', $pesan);
        }

        return $pesan;
    }
}
