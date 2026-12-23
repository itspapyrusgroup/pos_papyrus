<?php

namespace App\Services\Procurement;

use App\Models\PermintaanBarang;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Purchasing. Setiap laporan mengembalikan struktur seragam sehingga tampilan HTML dan ekspor Excel/CSV memakai data yang sama:
 *  ['judul' => string, 'kolom' => [[nama, tipe]], 'baris' => [[...]], 'total' => ?array, 'grafik' => ?array]
 * Tipe kolom: teks | rp | angka | tanggal | persen. Nilai tanggal berupa string dd/mm/yyyy.
 *
 * $f: dari, sampai (Y-m-d), perusahaan_id, cabang_id, cabang_ids (batas akses user; null = semua), plus parameter khusus laporan.
 */
class LaporanService
{
    public const DAFTAR = [
        'pr-outstanding' => ['PR Outstanding', 'PR disetujui yang belum seluruhnya dibuat PO, beserta umurnya.'],
        'po-outstanding' => ['PO Outstanding', 'PO terbit yang barangnya belum diterima penuh, termasuk keterlambatan.'],
        'pengeluaran' => ['Pengeluaran', 'Komitmen PO terbit per badan usaha, cabang, departemen, kategori, supplier, atau periode.'],
        'harga' => ['Riwayat Harga', 'Harga beli per item dan supplier, dengan tren.'],
        'vendor' => ['Performa Vendor', 'Ketepatan waktu, reject QC, dan rating otomatis.'],
        'leadtime' => ['Lead Time', 'Durasi PR → PO → GR → Distribusi.'],
        'budget' => ['Realisasi vs Budget', 'Pagu, komitmen PO, dan aktual terima per kategori.'],
    ];

    public const DIMENSI = ['perusahaan' => 'Badan Usaha', 'cabang' => 'Cabang', 'departemen' => 'Departemen', 'kategori' => 'Kategori Budget', 'supplier' => 'Supplier', 'periode' => 'Periode (bulan)'];

    private const PO_TERBIT = ['ORDERED', 'PARTIAL_RECEIVED', 'RECEIVED', 'CLOSED'];

    public function __construct(private BudgetService $budget, private VendorPerformaService $performa)
    {
    }

    public static function tgl($v): string
    {
        return $v ? Carbon::parse($v)->format('d/m/Y') : '';
    }

    public function jalankan(string $kode, array $f): array
    {
        return match ($kode) {
            'pr-outstanding' => $this->prOutstanding($f),
            'po-outstanding' => $this->poOutstanding($f),
            'pengeluaran' => $this->pengeluaran($f),
            'harga' => $this->harga($f),
            'vendor' => $this->vendor($f),
            'leadtime' => $this->leadtime($f),
            'budget' => $this->laporanBudget($f),
            'akuntansi-po' => $this->akuntansiPo($f),
            'akuntansi-gr' => $this->akuntansiGr($f),
            default => abort(404),
        };
    }

    private function rentang($q, string $kolom, array $f)
    {
        return $q->when($f['dari'] ?? null, fn ($w, $v) => $w->whereDate($kolom, '>=', $v))
            ->when($f['sampai'] ?? null, fn ($w, $v) => $w->whereDate($kolom, '<=', $v));
    }

    public function prOutstanding(array $f): array
    {
        $prs = PermintaanBarang::query()->with(['pembuat', 'cabang', 'perusahaan', 'kategoriBudget', 'items'])
            ->whereIn('status', [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO])
            ->when($f['perusahaan_id'] ?? null, fn ($q, $v) => $q->where('perusahaan_id', $v))
            ->when($f['cabang_id'] ?? null, fn ($q, $v) => $q->where('cabang_id', $v))
            ->when(($f['cabang_ids'] ?? null) !== null, fn ($q) => $q->whereIn('cabang_id', $f['cabang_ids']))
            ->orderBy('tanggal_permintaan')->get();

        $baris = $prs->map(function ($pr) {
            $sisaNilai = $pr->items->sum(fn ($i) => max((float) ($i->qty_disetujui ?? $i->qty) - (float) $i->qty_po, 0) * (float) $i->harga_estimasi);
            $umur = (int) Carbon::parse($pr->tanggal_permintaan)->diffInDays(today());

            return [$pr->nomor_permintaan, self::tgl($pr->tanggal_permintaan), $umur, $pr->pembuat?->name, $pr->cabang?->nama, $pr->perusahaan?->kode,
                $pr->kategoriBudget?->nama, PermintaanBarang::labelStatus($pr->status), round($sisaNilai, 2)];
        })->all();

        return [
            'judul' => 'PR Outstanding (belum di-PO)',
            'kolom' => [['No. PR', 'teks'], ['Tanggal', 'tanggal'], ['Umur (hari)', 'angka'], ['Pemohon', 'teks'], ['Cabang', 'teks'], ['BU', 'teks'], ['Kategori', 'teks'], ['Status', 'teks'], ['Sisa Nilai Estimasi', 'rp']],
            'baris' => $baris,
            'total' => [8 => array_sum(array_column($baris, 8))],
        ];
    }

    public function poOutstanding(array $f): array
    {
        $po = DB::table('pesanan_pembelian as p')
            ->join('pemasok as s', 's.id', '=', 'p.pemasok_id')
            ->leftJoin('perusahaan as bu', 'bu.id', '=', 'p.perusahaan_id')
            ->whereIn('p.status', ['ORDERED', 'PARTIAL_RECEIVED'])
            ->when($f['perusahaan_id'] ?? null, fn ($q, $v) => $q->where('p.perusahaan_id', $v))
            ->when($f['cabang_id'] ?? null, fn ($q, $v) => $q->where('p.cabang_id', $v))
            ->when(($f['cabang_ids'] ?? null) !== null, fn ($q) => $q->whereIn('p.cabang_id', $f['cabang_ids']))
            ->orderBy('p.estimasi_tiba')->get(['p.id', 'p.nomor_po', 'p.tanggal_po', 'p.estimasi_tiba', 'p.status', 'p.grand_total', 's.nama as vendor', 'bu.kode as bu']);

        $dipesan = DB::table('pesanan_pembelian_item')->whereIn('pesanan_pembelian_id', $po->pluck('id'))->groupBy('pesanan_pembelian_id')->selectRaw('pesanan_pembelian_id, SUM(qty) as q')->pluck('q', 'pesanan_pembelian_id');
        $diterima = DB::table('penerimaan_barang_item as g')->join('penerimaan_barang as h', 'h.id', '=', 'g.penerimaan_barang_id')
            ->where('h.status', 'POSTED')->whereIn('h.pesanan_pembelian_id', $po->pluck('id'))->groupBy('h.pesanan_pembelian_id')
            ->selectRaw('h.pesanan_pembelian_id as pid, SUM(g.qty_terima) as q')->pluck('q', 'pid');
        $retur = DB::table('retur_pembelian_item as ri')->join('retur_pembelian as r', 'r.id', '=', 'ri.retur_pembelian_id')
            ->whereNull('r.dibatalkan_at')->whereIn('r.pesanan_pembelian_id', $po->pluck('id'))->groupBy('r.pesanan_pembelian_id')
            ->selectRaw('r.pesanan_pembelian_id as pid, SUM(ri.qty) as q')->pluck('q', 'pid');

        $baris = $po->map(function ($p) use ($dipesan, $diterima, $retur) {
            $pesan = (float) ($dipesan[$p->id] ?? 0);
            $terima = max((float) ($diterima[$p->id] ?? 0) - (float) ($retur[$p->id] ?? 0), 0);
            $telat = $p->estimasi_tiba && Carbon::parse($p->estimasi_tiba)->lt(today()) ? (int) Carbon::parse($p->estimasi_tiba)->diffInDays(today()) : 0;

            return [$p->nomor_po, $p->vendor, $p->bu, self::tgl($p->tanggal_po), self::tgl($p->estimasi_tiba), $telat, $pesan, $terima,
                $pesan > 0 ? min(round($terima / $pesan * 100, 1), 100) : 0, (float) $p->grand_total];
        })->all();

        return [
            'judul' => 'PO Outstanding (belum diterima penuh)',
            'kolom' => [['No. PO', 'teks'], ['Vendor', 'teks'], ['BU', 'teks'], ['Tgl PO', 'tanggal'], ['Estimasi Tiba', 'tanggal'], ['Terlambat (hari)', 'angka'], ['Qty Dipesan', 'angka'], ['Qty Diterima', 'angka'], ['% Diterima', 'persen'], ['Nilai PO', 'rp']],
            'baris' => $baris,
            'total' => [9 => array_sum(array_column($baris, 9))],
        ];
    }

    public function pengeluaran(array $f): array
    {
        $dim = array_key_exists($f['dimensi'] ?? '', self::DIMENSI) ? $f['dimensi'] : 'supplier';
        $ekspr = match ($dim) {
            'perusahaan' => "COALESCE(bu.kode, '-')",
            'cabang' => "COALESCE(c.nama, '-')",
            'departemen' => "COALESCE(d.nama, '-')",
            'kategori' => "COALESCE(k.nama, 'Tanpa kategori')",
            'supplier' => 's.nama',
            'periode' => "DATE_FORMAT(p.tanggal_po, '%Y-%m')",
        };
        if (DB::getDriverName() === 'sqlite' && $dim === 'periode') {
            $ekspr = "strftime('%Y-%m', p.tanggal_po)";
        }

        $q = DB::table('pesanan_pembelian_item as i')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->join('pemasok as s', 's.id', '=', 'p.pemasok_id')
            ->leftJoin('perusahaan as bu', 'bu.id', '=', 'p.perusahaan_id')
            ->leftJoin('cabang as c', 'c.id', '=', 'p.cabang_id')
            ->leftJoin('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
            ->leftJoin('permintaan_barang as pr', 'pr.id', '=', 'pi.permintaan_barang_id')
            ->leftJoin('departemen as d', 'd.id', '=', 'pr.departemen_id')
            ->leftJoin('kategori_budget as k', 'k.id', '=', 'pr.kategori_budget_id')
            ->whereIn('p.status', self::PO_TERBIT)
            ->when($f['perusahaan_id'] ?? null, fn ($w, $v) => $w->where('p.perusahaan_id', $v))
            ->when($f['cabang_id'] ?? null, fn ($w, $v) => $w->where('p.cabang_id', $v))
            ->when(($f['cabang_ids'] ?? null) !== null, fn ($w) => $w->whereIn('p.cabang_id', $f['cabang_ids']));
        $this->rentang($q, 'p.tanggal_po', $f);

        $baris = $q->groupByRaw($ekspr)->orderByDesc(DB::raw('SUM(i.subtotal)'))
            ->selectRaw("{$ekspr} as grup, COUNT(DISTINCT p.id) as jml_po, SUM(i.qty) as qty, SUM(i.subtotal) as total")->get()
            ->map(fn ($r) => [$r->grup, (int) $r->jml_po, (float) $r->qty, (float) $r->total])->all();
        $jumlah = array_sum(array_column($baris, 3));
        $baris = array_map(fn ($r) => [...$r, $jumlah > 0 ? round($r[3] / $jumlah * 100, 1) : 0], $baris);

        return [
            'judul' => 'Pengeluaran per ' . self::DIMENSI[$dim],
            'kolom' => [[self::DIMENSI[$dim], 'teks'], ['Jumlah PO', 'angka'], ['Qty', 'angka'], ['Nilai (sebelum PPN & ongkir)', 'rp'], ['% Total', 'persen']],
            'baris' => $baris,
            'total' => [3 => $jumlah],
            'dimensi' => $dim,
        ];
    }

    public function harga(array $f): array
    {
        $q = DB::table('harga_supplier_history as h')
            ->join('pemasok as s', 's.id', '=', 'h.pemasok_id')
            ->join('produk as pr', 'pr.id', '=', 'h.produk_id')
            ->when($f['produk_id'] ?? null, fn ($w, $v) => $w->where('h.produk_id', $v))
            ->when(trim((string) ($f['q'] ?? '')) !== '', fn ($w) => $w->where(fn ($x) => $x->where('pr.kode', 'like', '%' . trim($f['q']) . '%')->orWhere('pr.nama', 'like', '%' . trim($f['q']) . '%')))
            ->when($f['pemasok_id'] ?? null, fn ($w, $v) => $w->where('h.pemasok_id', $v))
            ->when($f['perusahaan_id'] ?? null, fn ($w, $v) => $w->where('h.perusahaan_id', $v));
        $cabangFilter = $f['cabang_id'] ?? null;
        $cabangIds = $f['cabang_ids'] ?? null;
        if ($cabangFilter || $cabangIds !== null) {
            $q->whereNotNull('h.pesanan_pembelian_id')->whereExists(function ($sub) use ($cabangFilter, $cabangIds) {
                $sub->select(DB::raw(1))->from('pesanan_pembelian as p')->whereColumn('p.id', 'h.pesanan_pembelian_id')
                    ->when($cabangFilter, fn ($w) => $w->where('p.cabang_id', $cabangFilter))
                    ->when($cabangIds !== null, fn ($w) => $w->whereIn('p.cabang_id', $cabangIds));
            });
        }
        $this->rentang($q, 'h.tanggal', $f);
        $data = $q->orderBy('h.tanggal')->orderBy('h.id')->limit(5000)->get(['h.tanggal', 'pr.kode', 'pr.nama as barang', 's.nama as supplier', 'h.qty', 'h.satuan', 'h.harga', 'h.nomor_po', 'h.sumber']);

        $baris = $data->map(fn ($r) => [self::tgl($r->tanggal), $r->kode, $r->barang, $r->supplier, (float) $r->qty, $r->satuan, (float) $r->harga, $r->nomor_po, $r->sumber])->all();

        // Tren: harga rata-rata per bulan untuk item yang dipilih.
        $grafik = null;
        if ($data->pluck('kode')->unique()->count() === 1) {
            $perBulan = $data->groupBy(fn ($r) => substr((string) $r->tanggal, 0, 7))->map(fn ($g) => round($g->avg('harga'), 2));
            $grafik = ['judul' => 'Tren harga rata-rata per bulan', 'label' => $perBulan->keys()->all(), 'nilai' => $perBulan->values()->all()];
        }

        return [
            'judul' => 'Riwayat Harga',
            'kolom' => [['Tanggal', 'tanggal'], ['Kode', 'teks'], ['Barang', 'teks'], ['Supplier', 'teks'], ['Qty', 'angka'], ['Satuan', 'teks'], ['Harga', 'rp'], ['No. PO', 'teks'], ['Sumber', 'teks']],
            'baris' => $baris, 'total' => null, 'grafik' => $grafik,
        ];
    }

    public function vendor(array $f): array
    {
        $baris = DB::table('pemasok as s')->where('s.status', true)->orderBy('s.nama')->get(['s.id', 's.nama', 's.rating_manual', 's.rating_otomatis'])->map(function ($s) use ($f) {
            $po = DB::table('pesanan_pembelian as p')->where('p.pemasok_id', $s->id)->whereIn('p.status', self::PO_TERBIT)
                ->when($f['perusahaan_id'] ?? null, fn ($w, $v) => $w->where('p.perusahaan_id', $v))
                ->when($f['cabang_id'] ?? null, fn ($w, $v) => $w->where('p.cabang_id', $v))
                ->when(($f['cabang_ids'] ?? null) !== null, fn ($w) => $w->whereIn('p.cabang_id', $f['cabang_ids']));
            $this->rentang($po, 'p.tanggal_po', $f);
            $poRows = $po->get(['p.id', 'p.estimasi_tiba', 'p.grand_total']);
            if ($poRows->isEmpty()) {
                return null;
            }
            $gr = DB::table('penerimaan_barang as g')->where('g.status', 'POSTED')->whereIn('g.pesanan_pembelian_id', $poRows->pluck('id'))->get(['g.id', 'g.pesanan_pembelian_id', 'g.tanggal_penerimaan']);
            $estimasi = $poRows->pluck('estimasi_tiba', 'id');
            $tepat = $gr->filter(fn ($g) => !$estimasi[$g->pesanan_pembelian_id] || $g->tanggal_penerimaan <= $estimasi[$g->pesanan_pembelian_id])->count();
            $agg = DB::table('penerimaan_barang_item')->whereIn('penerimaan_barang_id', $gr->pluck('id'))->selectRaw('COALESCE(SUM(qty_terima),0) as t, COALESCE(SUM(qty_reject),0) as r')->first();
            $fisik = (float) $agg->t + (float) $agg->r;

            return [$s->nama, $poRows->count(), (float) $poRows->sum('grand_total'), $gr->count(),
                $gr->count() ? round($tepat / $gr->count() * 100, 1) : null, $fisik > 0 ? round((float) $agg->r / $fisik * 100, 1) : 0,
                $s->rating_otomatis !== null ? (float) $s->rating_otomatis : null, $s->rating_manual !== null ? (float) $s->rating_manual : null];
        })->filter()->values()->all();

        return [
            'judul' => 'Performa Vendor',
            'kolom' => [['Vendor', 'teks'], ['Jumlah PO', 'angka'], ['Nilai PO', 'rp'], ['Jumlah GR', 'angka'], ['On-time %', 'persen'], ['Reject %', 'persen'], ['Rating Otomatis', 'angka'], ['Rating Manual', 'angka']],
            'baris' => $baris, 'total' => null,
        ];
    }

    public function leadtime(array $f): array
    {
        $prs = PermintaanBarang::query()->with('pembuat')->whereNotNull('diajukan_at')
            ->when($f['perusahaan_id'] ?? null, fn ($q, $v) => $q->where('perusahaan_id', $v))
            ->when($f['cabang_id'] ?? null, fn ($q, $v) => $q->where('cabang_id', $v))
            ->when(($f['cabang_ids'] ?? null) !== null, fn ($q) => $q->whereIn('cabang_id', $f['cabang_ids']));
        $this->rentang($prs, 'tanggal_permintaan', $f);
        $prs = $prs->orderByDesc('id')->limit(1000)->get();
        $ids = $prs->pluck('id');

        $setuju = DB::table('approval')->where('dokumen_type', ApprovalService::TIPE)->whereIn('dokumen_id', $ids)->where('status', 'DISETUJUI')
            ->groupBy('dokumen_id')->selectRaw('dokumen_id, MAX(acted_at) as t')->pluck('t', 'dokumen_id');
        $po = DB::table('pesanan_pembelian_item as i')->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->join('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')->whereIn('pi.permintaan_barang_id', $ids)->whereNotNull('p.diterbitkan_at')
            ->groupBy('pi.permintaan_barang_id')->selectRaw('pi.permintaan_barang_id as pid, MIN(p.diterbitkan_at) as t')->pluck('t', 'pid');
        $gr = DB::table('penerimaan_barang_item as g')->join('penerimaan_barang as h', 'h.id', '=', 'g.penerimaan_barang_id')
            ->join('pesanan_pembelian_item as i', 'i.id', '=', 'g.pesanan_pembelian_item_id')->join('permintaan_barang_item as pi', 'pi.id', '=', 'i.permintaan_barang_item_id')
            ->where('h.status', 'POSTED')->whereIn('pi.permintaan_barang_id', $ids)->groupBy('pi.permintaan_barang_id')
            ->selectRaw('pi.permintaan_barang_id as pid, MIN(h.tanggal_penerimaan) as t')->pluck('t', 'pid');
        $dst = DB::table('distribusi')->where('status', 'DITERIMA')->whereIn('permintaan_barang_id', $ids)->groupBy('permintaan_barang_id')
            ->selectRaw('permintaan_barang_id as pid, MAX(dikonfirmasi_at) as t')->pluck('t', 'pid');

        $selisih = fn ($a, $b) => ($a && $b) ? max((int) Carbon::parse($a)->startOfDay()->diffInDays(Carbon::parse($b)->startOfDay()), 0) : null;
        $baris = $prs->map(function ($pr) use ($setuju, $po, $gr, $dst, $selisih) {
            $aj = $pr->diajukan_at;
            $sj = $setuju[$pr->id] ?? null;
            $p = $po[$pr->id] ?? null;
            $g = $gr[$pr->id] ?? null;
            $d = $dst[$pr->id] ?? null;

            return [$pr->nomor_permintaan, self::tgl($aj), $selisih($aj, $sj), $selisih($sj, $p), $selisih($p, $g), $selisih($g, $d), $selisih($aj, $d)];
        })->all();

        $rata = fn (int $i) => ($v = array_filter(array_column($baris, $i), fn ($x) => $x !== null)) ? round(array_sum($v) / count($v), 1) : null;

        return [
            'judul' => 'Lead Time PR → PO → GR → Distribusi (hari)',
            'kolom' => [['No. PR', 'teks'], ['Diajukan', 'tanggal'], ['Ajukan → Setuju', 'angka'], ['Setuju → PO', 'angka'], ['PO → GR pertama', 'angka'], ['GR → Distribusi', 'angka'], ['Total Ajukan → Distribusi', 'angka']],
            'baris' => $baris,
            'rata' => [2 => $rata(2), 3 => $rata(3), 4 => $rata(4), 5 => $rata(5), 6 => $rata(6)],
            'total' => null,
        ];
    }

    public function laporanBudget(array $f): array
    {
        $periode = preg_match('/^\d{4}-\d{2}$/', (string) ($f['periode'] ?? '')) ? $f['periode'] : BudgetService::periode();
        $baris = collect($this->budget->ringkasan($periode, $f['perusahaan_id'] ?? null, $f['cabang_ids'] ?? null))->map(fn ($r) => [
            $r['nama'], $r['pagu'], $r['komitmen'], $r['aktual'], $r['sisa'], $r['persen'],
        ])->all();

        return [
            'judul' => 'Realisasi vs Budget — ' . $periode,
            'kolom' => [['Kategori', 'teks'], ['Pagu', 'rp'], ['Komitmen (PO terbit)', 'rp'], ['Aktual (GR)', 'rp'], ['Sisa Pagu', 'rp'], ['% Terpakai', 'persen']],
            'baris' => $baris, 'total' => null,
        ];
    }

    /** Ekspor generik untuk software akuntansi: satu baris per baris PO. Pemetaan kolom final menyusul. */
    public function akuntansiPo(array $f): array
    {
        $q = DB::table('pesanan_pembelian_item as i')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'i.pesanan_pembelian_id')
            ->join('pemasok as s', 's.id', '=', 'p.pemasok_id')
            ->join('produk as pr', 'pr.id', '=', 'i.produk_id')
            ->leftJoin('perusahaan as bu', 'bu.id', '=', 'p.perusahaan_id')
            ->leftJoin('cabang as c', 'c.id', '=', 'p.cabang_id')
            ->whereIn('p.status', self::PO_TERBIT)
            ->when($f['perusahaan_id'] ?? null, fn ($w, $v) => $w->where('p.perusahaan_id', $v))
            ->when(($f['cabang_ids'] ?? null) !== null, fn ($w) => $w->whereIn('p.cabang_id', $f['cabang_ids']));
        $this->rentang($q, 'p.tanggal_po', $f);
        $baris = $q->orderBy('p.tanggal_po')->orderBy('p.id')->orderBy('i.id')->get([
            'p.nomor_po', 'p.tanggal_po', 'bu.kode as bu', 's.kode as kode_supplier', 's.nama as supplier', 'p.top_kode', 'c.nama as cabang', 'p.status',
            'pr.kode as kode_barang', 'pr.nama as barang', 'i.qty', 'i.satuan', 'i.harga', 'i.diskon', 'i.subtotal', 'p.ppn_aktif', 'p.ppn_nilai', 'p.ongkir', 'p.grand_total',
        ])->map(fn ($r) => [$r->nomor_po, self::tgl($r->tanggal_po), $r->bu, $r->kode_supplier, $r->supplier, $r->top_kode, $r->cabang, $r->status, $r->kode_barang, $r->barang,
            (float) $r->qty, $r->satuan, (float) $r->harga, (float) $r->diskon, (float) $r->subtotal, $r->ppn_aktif ? 'Y' : 'N', (float) $r->ppn_nilai, (float) $r->ongkir, (float) $r->grand_total])->all();

        return [
            'judul' => 'Ekspor Akuntansi — PO',
            'kolom' => [['No. PO', 'teks'], ['Tanggal PO', 'tanggal'], ['Badan Usaha', 'teks'], ['Kode Supplier', 'teks'], ['Supplier', 'teks'], ['TOP', 'teks'], ['Cabang', 'teks'], ['Status', 'teks'],
                ['Kode Barang', 'teks'], ['Nama Barang', 'teks'], ['Qty', 'angka'], ['Satuan', 'teks'], ['Harga', 'rp'], ['Diskon', 'rp'], ['Subtotal', 'rp'], ['PPN', 'teks'], ['Nilai PPN (PO)', 'rp'], ['Ongkir (PO)', 'rp'], ['Grand Total (PO)', 'rp']],
            'baris' => $baris, 'total' => null,
        ];
    }

    /** Ekspor generik GR untuk software akuntansi: satu baris per baris GR. */
    public function akuntansiGr(array $f): array
    {
        $q = DB::table('penerimaan_barang_item as g')
            ->join('penerimaan_barang as h', 'h.id', '=', 'g.penerimaan_barang_id')
            ->join('pesanan_pembelian as p', 'p.id', '=', 'h.pesanan_pembelian_id')
            ->join('pesanan_pembelian_item as i', 'i.id', '=', 'g.pesanan_pembelian_item_id')
            ->join('pemasok as s', 's.id', '=', 'p.pemasok_id')
            ->join('produk as pr', 'pr.id', '=', 'g.produk_id')
            ->leftJoin('perusahaan as bu', 'bu.id', '=', 'p.perusahaan_id')
            ->leftJoin('cabang as c', 'c.id', '=', 'h.cabang_id')
            ->where('h.status', 'POSTED')
            ->when($f['perusahaan_id'] ?? null, fn ($w, $v) => $w->where('p.perusahaan_id', $v))
            ->when(($f['cabang_ids'] ?? null) !== null, fn ($w) => $w->whereIn('h.cabang_id', $f['cabang_ids']));
        $this->rentang($q, 'h.tanggal_penerimaan', $f);
        $baris = $q->orderBy('h.tanggal_penerimaan')->orderBy('h.id')->orderBy('g.id')->get([
            'h.nomor_penerimaan', 'h.tanggal_penerimaan', 'h.nomor_surat_jalan', 'p.nomor_po', 'bu.kode as bu', 's.kode as kode_supplier', 's.nama as supplier', 'c.nama as gudang',
            'pr.kode as kode_barang', 'pr.nama as barang', 'g.qty_terima', 'g.qty_reject', 'i.satuan', 'i.harga', 'i.subtotal', 'i.qty as qty_po',
        ])->map(fn ($r) => [$r->nomor_penerimaan, self::tgl($r->tanggal_penerimaan), $r->nomor_surat_jalan, $r->nomor_po, $r->bu, $r->kode_supplier, $r->supplier, $r->gudang,
            $r->kode_barang, $r->barang, (float) $r->qty_terima, (float) $r->qty_reject, $r->satuan, (float) $r->harga,
            round((float) $r->qty_terima * ((float) $r->subtotal / max((float) $r->qty_po, 1)), 2)])->all();

        return [
            'judul' => 'Ekspor Akuntansi — Penerimaan Barang (GR)',
            'kolom' => [['No. GR', 'teks'], ['Tanggal Terima', 'tanggal'], ['No. Surat Jalan', 'teks'], ['No. PO', 'teks'], ['Badan Usaha', 'teks'], ['Kode Supplier', 'teks'], ['Supplier', 'teks'], ['Gudang', 'teks'],
                ['Kode Barang', 'teks'], ['Nama Barang', 'teks'], ['Qty Diterima', 'angka'], ['Qty Reject', 'angka'], ['Satuan', 'teks'], ['Harga PO', 'rp'], ['Nilai Diterima', 'rp']],
            'baris' => $baris, 'total' => null,
        ];
    }
}
