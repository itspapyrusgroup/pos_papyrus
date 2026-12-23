<?php

namespace App\Services\Procurement;

use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\DistribusiItem;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanBarangItem;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\PesananPembelian;
use App\Models\ReturPembelian;
use App\Models\User;
use App\Notifications\ProcurementNotification;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penerimaan barang (GR) parsial: posting stok, qty diterima di PO & PR, status PO, performa vendor — satu transaksi.
 * GR terposting tidak diedit; koreksi hanya lewat pembatalan yang membuat mutasi stok balik.
 */
class GoodsReceiptService
{
    public function __construct(
        private StokService $stok,
        private NomorDokumenService $nomor,
        private VendorPerformaService $performa,
    ) {
    }

    /** Qty bersih yang sudah diterima (lolos QC, belum dibatalkan, dikurangi retur aktif) untuk satu baris PO. */
    public function diterima(int $poItemId): float
    {
        $bruto = (float) PenerimaanBarangItem::query()->where('pesanan_pembelian_item_id', $poItemId)->sum('qty_terima');
        $retur = (float) \Illuminate\Support\Facades\DB::table('retur_pembelian_item as ri')
            ->join('retur_pembelian as r', 'r.id', '=', 'ri.retur_pembelian_id')
            ->join('penerimaan_barang_item as gi', 'gi.id', '=', 'ri.penerimaan_barang_item_id')
            ->where('gi.pesanan_pembelian_item_id', $poItemId)
            ->whereNull('r.dibatalkan_at')
            ->sum('ri.qty');

        return max(round($bruto - $retur, 2), 0);
    }

    public function sisa(\App\Models\PesananPembelianItem $item): float
    {
        return max(round((float) $item->qty - $this->diterima($item->id), 2), 0);
    }

    /**
     * @param array<string, mixed> $header tanggal_penerimaan, nomor_surat_jalan, catatan, foto_surat_jalan_path, foto_barang_path
     * @param array<int, array{qty?:float|string, reject?:float|string, alasan_reject?:?string, batch?:?string, expired_date?:?string, catatan?:?string}> $baris dikunci per id baris PO
     */
    public function terima(PesananPembelian $po, array $header, array $baris, User $user): PenerimaanBarang
    {
        return DB::transaction(function () use ($po, $header, $baris, $user) {
            $po = PesananPembelian::query()->with(['items.itemPr', 'pemasok'])->lockForUpdate()->findOrFail($po->id);

            if (!in_array($po->status, [PesananPembelian::DITERBITKAN, PesananPembelian::SEBAGIAN], true)) {
                throw $this->galat('Barang hanya bisa diterima untuk PO yang sudah diterbitkan dan belum selesai.');
            }

            $toleransi = (float) config('procurement.toleransi_terima_persen');
            $dipakai = [];

            foreach ($po->items as $item) {
                $in = $baris[$item->id] ?? [];
                $qty = round((float) ($in['qty'] ?? 0), 2);
                $reject = round((float) ($in['reject'] ?? 0), 2);
                if ($qty < 0 || $reject < 0) {
                    throw $this->galat('Qty tidak boleh negatif.');
                }
                if ($qty == 0 && $reject == 0) {
                    continue;
                }
                if ($reject > 0 && trim((string) ($in['alasan_reject'] ?? '')) === '') {
                    throw $this->galat("Alasan reject wajib diisi untuk {$item->produk?->nama}.");
                }

                $batas = round((float) $item->qty * (1 + $toleransi / 100), 2);
                $sisaToleransi = max(round($batas - $this->diterima($item->id), 2), 0);
                if ($qty + $reject > $sisaToleransi + PurchaseOrderService::TOLERANSI) {
                    $nama = $item->produk?->nama ?? "baris #{$item->id}";
                    throw $this->galat("Total qty diterima + reject {$nama} ({$qty} + {$reject}) melebihi sisa PO ({$this->sisa($item)}).");
                }

                $dipakai[] = [$item, $qty, $reject, $in];
            }

            if ($dipakai === []) {
                throw $this->galat('Isi qty diterima atau qty reject minimal pada satu baris.');
            }

            $gr = PenerimaanBarang::query()->create([
                'nomor_penerimaan' => $this->nomorGr(),
                'nomor_surat_jalan' => $header['nomor_surat_jalan'] ?? null,
                'pesanan_pembelian_id' => $po->id,
                'cabang_id' => $po->cabang_id,
                'tanggal_penerimaan' => $header['tanggal_penerimaan'] ?? now()->toDateString(),
                'status' => 'POSTED',
                'dibuat_oleh' => $user->id,
                'catatan' => $header['catatan'] ?? null,
                'foto_surat_jalan_path' => $header['foto_surat_jalan_path'] ?? null,
                'foto_barang_path' => $header['foto_barang_path'] ?? null,
            ]);

            foreach ($dipakai as [$item, $qty, $reject, $in]) {
                $gr->items()->create([
                    'pesanan_pembelian_item_id' => $item->id,
                    'produk_id' => $item->produk_id,
                    'qty_terima' => $qty,
                    'qty_reject' => $reject,
                    'alasan_reject' => $reject > 0 ? $in['alasan_reject'] : null,
                    'batch' => $in['batch'] ?? null,
                    'expired_date' => $in['expired_date'] ?? null,
                    'catatan' => $in['catatan'] ?? null,
                ]);

                if ($qty > 0) {
                    $this->stok->masuk($item->produk_id, $po->cabang_id, $qty, 'PEMBELIAN', 'penerimaan_barang', $gr->id, "GR {$gr->nomor_penerimaan} (PO {$po->nomor_po})");
                    $itemPr = $item->permintaan_barang_item_id
                        ? PermintaanBarangItem::query()->whereKey($item->permintaan_barang_item_id)->lockForUpdate()->first()
                        : null;
                    $itemPr?->increment('qty_diterima', $qty);
                }
            }

            $this->segarkanStatusPo($po);
            $this->performa->hitung($po->pemasok);

            AuditLog::catat($gr, 'posting', null, ['po' => $po->nomor_po, 'baris' => count($dipakai), 'status_po' => $po->refresh()->status], null, $user);
            $this->beritahuPemohon($po, 'Barang diterima', "Barang untuk PO {$po->nomor_po} diterima ({$gr->nomor_penerimaan}).", $gr->id);

            return $gr->refresh();
        });
    }

    public function batalkan(PenerimaanBarang $gr, string $alasan, User $user): PenerimaanBarang
    {
        if (trim($alasan) === '') {
            throw $this->galat('Alasan pembatalan GR wajib diisi.');
        }

        return DB::transaction(function () use ($gr, $alasan, $user) {
            $gr = PenerimaanBarang::query()->with('items')->lockForUpdate()->findOrFail($gr->id);
            if ($gr->status !== 'POSTED') {
                throw $this->galat('GR ini sudah dibatalkan.');
            }
            $po = PesananPembelian::query()->with(['items', 'pemasok'])->lockForUpdate()->findOrFail($gr->pesanan_pembelian_id);

            foreach ($gr->items as $it) {
                $qty = (float) $it->qty_terima;
                if ($qty > 0) {
                    $adaRetur = ReturPembelian::query()->whereNull('dibatalkan_at')
                        ->whereHas('items', fn ($q) => $q->where('penerimaan_barang_item_id', $it->id))->exists();
                    if ($adaRetur) {
                        throw $this->galat("Barang {$it->produk?->nama} sudah ada retur aktif. Batalkan retur terlebih dahulu sebelum membatalkan GR ini.");
                    }
                    // Cek apakah barang sudah terdistribusi atau masih ada distribusi aktif — tidak boleh batalkan GR bila sudah.
                    $itemPr = PermintaanBarangItem::query()->lockForUpdate()->find(optional($po->items->firstWhere('id', $it->pesanan_pembelian_item_id))->permintaan_barang_item_id);
                    if ($itemPr && (float) $itemPr->qty_didistribusi > 0) {
                        throw $this->galat("Barang {$it->produk?->nama} sudah terdistribusi. Batalkan distribusinya terlebih dahulu sebelum membatalkan GR ini.");
                    }
                    if ($itemPr && DistribusiItem::query()->where('permintaan_barang_item_id', $itemPr->id)
                        ->whereHas('distribusi', fn ($q) => $q->whereIn('status', [Distribusi::DRAFT, Distribusi::DIKIRIM]))->exists()) {
                        throw $this->galat("Barang {$it->produk?->nama} masih ada distribusi aktif. Batalkan distribusinya terlebih dahulu sebelum membatalkan GR ini.");
                    }
                    // Mutasi balik; gagal bila stok sudah terpakai/terdistribusi (saldo tidak cukup).
                    $this->stok->keluar($it->produk_id, $gr->cabang_id, $qty, 'PEMBATALAN_GR', 'penerimaan_barang', $gr->id, "Pembatalan GR {$gr->nomor_penerimaan}");
                    $itemPr?->update(['qty_diterima' => max((float) $itemPr->qty_diterima - $qty, 0)]);
                }
                $it->update(['qty_dibatalkan' => $qty, 'qty_terima' => 0]);
            }

            $gr->update(['status' => 'CANCELLED', 'dibatalkan_at' => now(), 'dibatalkan_oleh' => $user->id, 'alasan_batal' => $alasan]);
            $this->segarkanStatusPo($po);
            $this->performa->hitung($po->pemasok);

            AuditLog::catat($gr, 'batalkan', ['status' => 'POSTED'], ['status' => 'CANCELLED'], $alasan, $user);

            return $gr->refresh();
        });
    }

    /** ORDERED / PARTIAL_RECEIVED / RECEIVED dari total qty diterima. PO yang CLOSED atau CANCELLED tidak disentuh. */
    public function segarkanStatusPo(PesananPembelian $po): void
    {
        $po->refresh();
        if (!in_array($po->status, [PesananPembelian::DITERBITKAN, PesananPembelian::SEBAGIAN, PesananPembelian::DITERIMA], true)) {
            return;
        }

        $po->load('items');
        $total = (float) $po->items->sum('qty');
        $terima = (float) $po->items->sum(fn ($i) => $this->diterima($i->id));

        $status = PesananPembelian::DITERBITKAN;
        if ($total > 0 && $terima + PurchaseOrderService::TOLERANSI >= $total) {
            $status = PesananPembelian::DITERIMA;
        } elseif ($terima > 0) {
            $status = PesananPembelian::SEBAGIAN;
        }

        if ($status !== $po->status) {
            $po->update(['status' => $status]);
        }
    }

    private function nomorGr(): string
    {
        $periode = now()->format('ym');

        return sprintf('GR-%s-%04d', $periode, $this->nomor->berikutnya('GR', null, $periode));
    }

    private function beritahuPemohon(PesananPembelian $po, string $judul, string $pesan, int $grId): void
    {
        $po->loadMissing('items.itemPr.permintaanBarang');
        $ids = $po->items->map(fn ($i) => $i->itemPr?->permintaanBarang?->dibuat_oleh)->filter()->unique();
        foreach (User::query()->whereIn('id', $ids)->get() as $u) {
            $u->notify(new ProcurementNotification($judul, $pesan, route('procurement.gr.show', $grId), $grId));
        }
    }

    private function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['gr' => $pesan]);
    }
}
