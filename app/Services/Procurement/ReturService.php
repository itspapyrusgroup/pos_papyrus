<?php

namespace App\Services\Procurement;

use App\Models\AuditLog;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanBarangItem;
use App\Models\PermintaanBarangItem;
use App\Models\PesananPembelianItem;
use App\Models\ReturPembelian;
use App\Models\User;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Retur barang ke supplier dari GR yang sudah diposting: stok langsung keluar; pembatalan mengembalikan stok. */
class ReturService
{
    public function __construct(private StokService $stok, private NomorDokumenService $nomor, private GoodsReceiptService $gr)
    {
    }

    /** Qty GR yang masih boleh diretur (diterima − retur yang masih berlaku). */
    public function sisaRetur(PenerimaanBarangItem $item): float
    {
        $sudah = (float) DB::table('retur_pembelian_item as i')->join('retur_pembelian as r', 'r.id', '=', 'i.retur_pembelian_id')
            ->where('i.penerimaan_barang_item_id', $item->id)->whereNull('r.dibatalkan_at')->sum('i.qty');

        return max(round((float) $item->qty_terima - $sudah, 2), 0);
    }

    /** @param array<int,array{qty?:float|string,alasan?:?string}> $baris dikunci per id baris GR */
    public function buat(PenerimaanBarang $gr, string $tanggal, array $baris, ?string $catatan, User $user): ReturPembelian
    {
        return DB::transaction(function () use ($gr, $tanggal, $baris, $catatan, $user) {
            $gr = PenerimaanBarang::query()->with(['items', 'pesananPembelian'])->lockForUpdate()->findOrFail($gr->id);
            if ($gr->status !== 'POSTED') {
                throw $this->galat('Retur hanya bisa dibuat dari GR yang berstatus diposting.');
            }
            $tglCek = \Carbon\Carbon::parse($tanggal);
            if ($tglCek->gt(today())) {
                throw $this->galat('Tanggal retur tidak boleh di masa depan.');
            }
            if ($gr->tanggal_penerimaan && $tglCek->lt($gr->tanggal_penerimaan)) {
                throw $this->galat('Tanggal retur tidak boleh sebelum tanggal penerimaan barang.');
            }

            $dipakai = [];
            foreach ($gr->items as $item) {
                $qty = round((float) ($baris[$item->id]['qty'] ?? 0), 2);
                if ($qty <= 0) {
                    continue;
                }
                $sisa = $this->sisaRetur($item);
                if ($qty > $sisa + 0.001) {
                    throw $this->galat("Qty retur ({$qty}) melebihi sisa yang bisa diretur ({$sisa}) untuk {$item->produk?->nama}.");
                }
                $alasan = trim((string) ($baris[$item->id]['alasan'] ?? ''));
                if ($alasan === '') {
                    throw $this->galat('Alasan retur wajib diisi untuk setiap barang yang diretur.');
                }
                $dipakai[] = [$item, $qty, $alasan];
            }
            if (!$dipakai) {
                throw $this->galat('Isi minimal satu barang dengan qty retur lebih dari 0.');
            }

            $tgl = \Carbon\Carbon::parse($tanggal);
            $retur = ReturPembelian::query()->create([
                'nomor_retur' => sprintf('RTB-%s-%04d', $tgl->format('ym'), $this->nomor->berikutnya('RTB', null, $tgl->format('ym'))),
                'penerimaan_barang_id' => $gr->id,
                'pesanan_pembelian_id' => $gr->pesanan_pembelian_id,
                'pemasok_id' => $gr->pesananPembelian->pemasok_id,
                'cabang_id' => $gr->cabang_id,
                'tanggal_retur' => $tgl->toDateString(),
                'status' => 'POSTED',
                'dibuat_oleh' => $user->id,
                'catatan' => $catatan,
            ]);

            foreach ($dipakai as [$item, $qty, $alasan]) {
                $retur->items()->create(['penerimaan_barang_item_id' => $item->id, 'produk_id' => $item->produk_id, 'qty' => $qty, 'alasan_retur' => $alasan]);
                $this->stok->keluar($item->produk_id, $gr->cabang_id, $qty, 'RETUR', 'retur_pembelian', $retur->id, "Retur {$retur->nomor_retur} (GR {$gr->nomor_penerimaan})");

                // Kurangi qty_diterima di baris PR agar sisaDistribusi() tidak menghitung lebih.
                $poItem = PesananPembelianItem::query()->find($item->pesanan_pembelian_item_id);
                if ($poItem?->permintaan_barang_item_id) {
                    $itemPr = PermintaanBarangItem::query()->whereKey($poItem->permintaan_barang_item_id)->lockForUpdate()->first();
                    $itemPr?->update(['qty_diterima' => max(round((float) $itemPr->qty_diterima - $qty, 2), 0)]);
                }
            }

            if ($gr->pesananPembelian) {
                $this->gr->segarkanStatusPo($gr->pesananPembelian);
            }
            AuditLog::catat($retur, 'buat', null, ['gr' => $gr->nomor_penerimaan, 'baris' => count($dipakai)], $catatan, $user);

            return $retur->refresh();
        });
    }

    public function batal(ReturPembelian $retur, string $alasan, User $user): ReturPembelian
    {
        if (trim($alasan) === '') {
            throw $this->galat('Alasan pembatalan retur wajib diisi.');
        }

        return DB::transaction(function () use ($retur, $alasan, $user) {
            $retur = ReturPembelian::query()->with('items')->lockForUpdate()->findOrFail($retur->id);
            if ($retur->dibatalkan()) {
                throw $this->galat('Retur ini sudah dibatalkan.');
            }
            foreach ($retur->items as $it) {
                $this->stok->masuk($it->produk_id, $retur->cabang_id, (float) $it->qty, 'PEMBATALAN_RETUR', 'retur_pembelian', $retur->id, "Pembatalan retur {$retur->nomor_retur}");

                // Kembalikan qty_diterima di baris PR.
                $grItem = PenerimaanBarangItem::query()->find($it->penerimaan_barang_item_id);
                $poItem = $grItem ? PesananPembelianItem::query()->find($grItem->pesanan_pembelian_item_id) : null;
                if ($poItem?->permintaan_barang_item_id) {
                    $itemPr = PermintaanBarangItem::query()->whereKey($poItem->permintaan_barang_item_id)->lockForUpdate()->first();
                    $itemPr?->increment('qty_diterima', (float) $it->qty);
                }
            }
            $retur->update(['dibatalkan_at' => now(), 'dibatalkan_oleh' => $user->id, 'alasan_batal' => $alasan]);
            $retur->loadMissing('pesananPembelian');
            if ($retur->pesananPembelian) {
                $this->gr->segarkanStatusPo($retur->pesananPembelian);
            }
            AuditLog::catat($retur, 'batalkan', ['status' => 'POSTED'], ['status' => 'DIBATALKAN'], $alasan, $user);

            return $retur->refresh();
        });
    }

    private function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['retur' => $pesan]);
    }
}
