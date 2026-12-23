<?php

namespace App\Services\Procurement;

use App\Models\AuditLog;
use App\Models\HargaSupplierHistory;
use App\Models\Pemasok;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\PesananPembelian;
use App\Models\PesananPembelianItem;
use App\Models\Perusahaan;
use App\Models\User;
use App\Notifications\ProcurementNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Konsolidasi PR → PO per vendor.
 *
 * Qty PR yang sudah dialokasikan ke PO (draft maupun terbit) dicatat di `permintaan_barang_item.qty_po`
 * sebagai reservasi, sehingga satu baris PR tidak bisa dialokasikan melebihi qty yang disetujui.
 * Pembatalan PO melepas reservasi dan status PR dihitung ulang dari qty per baris.
 */
class PurchaseOrderService
{
    public const TOLERANSI = 0.0001;

    public function __construct(private NomorDokumenService $nomor, private BudgetService $budget)
    {
    }

    /** Sisa qty baris PR yang belum dialokasikan ke PO. */
    public function outstanding(PermintaanBarangItem $item): float
    {
        return max(round($item->qtyEfektif() - (float) $item->qty_po, 2), 0);
    }

    /** Nomor PO per badan usaha, mis. 260712/1/CKU (format di config/procurement.php). */
    public function nomorPo(Perusahaan $bu, ?CarbonInterface $tanggal = null): string
    {
        $tanggal ??= now();
        $periode = $tanggal->format('ymd');
        $urut = $this->nomor->berikutnya('PO', $bu->id, $periode);

        return strtr(config('procurement.format_po'), [
            '{YYMMDD}' => $periode,
            '{URUT}' => (string) $urut,
            '{KODE}' => $bu->kodeUntukPo(),
        ]);
    }

    /**
     * Harga beli terakhir per produk (maks. $limit pembelian), opsional dibatasi satu vendor.
     *
     * @return Collection<int, HargaSupplierHistory>
     */
    public function hargaTerakhir(int $produkId, int $limit = 3, ?int $pemasokId = null): Collection
    {
        return HargaSupplierHistory::query()
            ->with('pemasok:id,nama')
            ->where('produk_id', $produkId)
            ->when($pemasokId, fn ($q) => $q->where('pemasok_id', $pemasokId))
            ->orderByDesc('tanggal')->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Buat draft PO dari baris-baris PR yang dipilih; baris dikelompokkan per (vendor, badan usaha).
     *
     * @param array<int, array{item_id:int, qty:float|string, pemasok_id:int, harga:float|string, diskon?:float|string}> $baris
     * @return Collection<int, PesananPembelian>
     */
    public function buatDraft(array $baris, int $cabangTujuanId, User $user): Collection
    {
        if ($baris === []) {
            throw $this->galat('Pilih minimal satu baris PR.');
        }

        return DB::transaction(function () use ($baris, $cabangTujuanId, $user) {
            $kelompok = [];
            $dipakai = [];

            foreach ($baris as $b) {
                $itemId = (int) $b['item_id'];
                if (isset($dipakai[$itemId])) {
                    throw $this->galat('Baris PR yang sama dipilih lebih dari sekali.');
                }
                $dipakai[$itemId] = true;

                $item = PermintaanBarangItem::query()->with(['permintaanBarang.cabang', 'produk.satuan'])->lockForUpdate()->find($itemId);
                if (!$item) {
                    throw $this->galat('Baris PR tidak ditemukan.');
                }
                $pr = $item->permintaanBarang;
                if (!in_array($pr->status, [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO], true)) {
                    throw $this->galat("{$pr->nomor_permintaan} belum disetujui atau sudah selesai di-PO.");
                }
                if (!$this->bolehAksesCabang($user, (int) $pr->cabang_id)) {
                    throw $this->galat("Anda tidak memiliki akses ke cabang PR {$pr->nomor_permintaan}.");
                }
                if (!$item->produk_id) {
                    throw $this->galat("“{$item->namaTampil()}” belum ditautkan ke master barang. Tautkan dulu sebelum membuat PO.");
                }

                $qty = round((float) $b['qty'], 2);
                if ($qty <= 0) {
                    throw $this->galat("Qty untuk {$item->namaTampil()} harus lebih dari 0.");
                }
                if ($qty > $this->outstanding($item) + self::TOLERANSI) {
                    throw $this->galat("Qty {$item->namaTampil()} melebihi sisa yang bisa di-PO ({$this->outstanding($item)}).");
                }

                $pemasok = Pemasok::query()->find((int) $b['pemasok_id']);
                if (!$pemasok || !$pemasok->status) {
                    throw $this->galat("Pilih vendor aktif untuk {$item->namaTampil()}.");
                }

                $perusahaanId = $pr->perusahaan_id ?? $pr->cabang?->perusahaan_id;
                if (!$perusahaanId) {
                    throw $this->galat("{$pr->nomor_permintaan} belum memiliki badan usaha.");
                }

                $kelompok[$pemasok->id . '|' . $perusahaanId]['pemasok'] = $pemasok;
                $kelompok[$pemasok->id . '|' . $perusahaanId]['perusahaan_id'] = $perusahaanId;
                $kelompok[$pemasok->id . '|' . $perusahaanId]['baris'][] = [
                    'item' => $item,
                    'qty' => $qty,
                    'harga' => max((float) $b['harga'], 0),
                    'diskon' => max((float) ($b['diskon'] ?? 0), 0),
                ];
            }

            $hasil = collect();
            foreach ($kelompok as $grup) {
                $hasil->push($this->buatPo($grup, $cabangTujuanId, $user));
            }

            return $hasil;
        });
    }

    private function buatPo(array $grup, int $cabangTujuanId, User $user): PesananPembelian
    {
        /** @var Pemasok $pemasok */
        $pemasok = $grup['pemasok'];
        $bu = Perusahaan::query()->findOrFail($grup['perusahaan_id']);
        $pertama = $grup['baris'][0]['item']->permintaan_barang_id;

        $po = PesananPembelian::query()->create([
            'nomor_po' => $this->nomorPo($bu),
            'permintaan_barang_id' => $pertama,
            'pemasok_id' => $pemasok->id,
            'cabang_id' => $cabangTujuanId,
            'perusahaan_id' => $bu->id,
            'tipe' => $pemasok->tipe === 'MARKETPLACE' ? 'MARKETPLACE' : 'STANDAR',
            'tanggal_po' => now()->toDateString(),
            'estimasi_tiba' => now()->addDays((int) $pemasok->lead_time_hari)->toDateString(),
            'top_kode' => $pemasok->top_kode,
            'status' => PesananPembelian::DRAFT,
            'dibuat_oleh' => $user->id,
        ]);

        foreach ($grup['baris'] as $b) {
            $this->tambahBaris($po, $b['item'], $b['qty'], $b['harga'], $b['diskon']);
        }

        $this->hitungTotal($po);

        $prIds = collect($grup['baris'])->pluck('item.permintaan_barang_id')->unique();
        foreach (PermintaanBarang::query()->whereIn('id', $prIds)->get() as $pr) {
            $this->sinkronStatusPr($pr);
        }

        AuditLog::catat($po, 'buat_draft', null, [
            'pemasok_id' => $pemasok->id, 'pr' => $prIds->values()->all(), 'grand_total' => $po->grand_total,
        ], null, $user);

        return $po->refresh();
    }

    private function tambahBaris(PesananPembelian $po, PermintaanBarangItem $item, float $qty, float $harga, float $diskon): PesananPembelianItem
    {
        $baris = $po->items()->create([
            'permintaan_barang_item_id' => $item->id,
            'produk_id' => $item->produk_id,
            'qty' => $qty,
            'satuan' => $item->satuan ?: $item->produk?->satuan?->nama,
            'harga' => $harga,
            'diskon' => $diskon,
            'subtotal' => $this->subtotalBaris($qty, $harga, $diskon),
            'catatan' => $item->catatan,
        ]);

        $item->increment('qty_po', $qty);

        return $baris;
    }

    private function subtotalBaris(float $qty, float $harga, float $diskon): float
    {
        return max(round($qty * $harga - $diskon, 2), 0);
    }

    public function hitungTotal(PesananPembelian $po): PesananPembelian
    {
        $po->loadMissing('items');
        $subtotal = round((float) $po->items->sum('subtotal'), 2);
        $dasar = max($subtotal - (float) $po->diskon, 0);
        $ppn = $po->ppn_aktif ? round($dasar * (float) config('procurement.ppn_persen') / 100, 2) : 0.0;

        $po->update([
            'subtotal' => $subtotal,
            'ppn_nilai' => $ppn,
            'grand_total' => round($dasar + $ppn + (float) $po->ongkir + (float) $po->biaya_lain, 2),
        ]);

        return $po;
    }

    /**
     * Simpan perubahan draft PO.
     *
     * @param array<string, mixed> $header
     * @param array<int, array{qty:float|string, harga:float|string, diskon?:float|string}> $baris dikunci per id baris PO; qty 0 = hapus baris
     */
    public function simpanDraft(PesananPembelian $po, array $header, array $baris, User $user): PesananPembelian
    {
        return DB::transaction(function () use ($po, $header, $baris, $user) {
            $po = PesananPembelian::query()->lockForUpdate()->findOrFail($po->id);
            if (!$po->bisaDiedit()) {
                throw $this->galat('PO yang sudah diterbitkan tidak bisa diedit. Gunakan Revisi atau Batalkan.');
            }

            $lama = $po->only(['tanggal_po', 'estimasi_tiba', 'diskon', 'ongkir', 'biaya_lain', 'ppn_aktif', 'grand_total']);
            $po->update($header);

            $prIds = [];
            foreach ($po->items()->get() as $baris_po) {
                $input = $baris[$baris_po->id] ?? null;
                if ($input === null) {
                    continue;
                }
                $item = PermintaanBarangItem::query()->lockForUpdate()->find($baris_po->permintaan_barang_item_id);
                $qtyBaru = round((float) $input['qty'], 2);
                if ($qtyBaru < 0) {
                    throw $this->galat('Qty baris PO tidak boleh negatif.');
                }
                $prIds[] = $item?->permintaan_barang_id;

                if ($qtyBaru == 0) {
                    $item?->decrement('qty_po', (float) $baris_po->qty);
                    $baris_po->delete();
                    continue;
                }

                $selisih = $qtyBaru - (float) $baris_po->qty;
                if ($item && $selisih > $this->outstanding($item) + self::TOLERANSI) {
                    throw $this->galat("Qty {$item->namaTampil()} melebihi sisa yang bisa di-PO.");
                }
                if ($item && abs($selisih) > 0) {
                    $selisih > 0 ? $item->increment('qty_po', $selisih) : $item->decrement('qty_po', -$selisih);
                }

                $harga = max((float) $input['harga'], 0);
                $diskon = max((float) ($input['diskon'] ?? 0), 0);
                $baris_po->update([
                    'qty' => $qtyBaru, 'harga' => $harga, 'diskon' => $diskon,
                    'subtotal' => $this->subtotalBaris($qtyBaru, $harga, $diskon),
                ]);
            }

            $po->refresh();
            if (!$po->items()->exists()) {
                throw $this->galat('PO harus memiliki minimal satu baris. Gunakan Batalkan bila PO tidak jadi dibuat.');
            }

            $this->hitungTotal($po);
            foreach (PermintaanBarang::query()->whereIn('id', array_filter(array_unique($prIds)))->get() as $pr) {
                $this->sinkronStatusPr($pr);
            }

            AuditLog::catat($po, 'ubah_draft', $lama, $po->only(array_keys($lama)), null, $user);

            return $po->refresh();
        });
    }

    public function terbitkan(PesananPembelian $po, User $user): PesananPembelian
    {
        return DB::transaction(function () use ($po, $user) {
            $po = PesananPembelian::query()->with(['items.produk', 'pemasok'])->lockForUpdate()->findOrFail($po->id);

            if ($po->status !== PesananPembelian::DRAFT) {
                throw $this->galat('Hanya PO berstatus Draft yang bisa diterbitkan.');
            }
            if ($po->items->isEmpty()) {
                throw $this->galat('PO belum memiliki baris barang.');
            }
            if ($po->items->contains(fn ($i) => (float) $i->harga <= 0)) {
                throw $this->galat('Semua baris harus memiliki harga lebih dari 0 sebelum PO diterbitkan.');
            }
            if ($po->tipe === 'MARKETPLACE' && trim((string) $po->nama_toko) === '') {
                throw $this->galat('PO marketplace wajib mengisi nama toko.');
            }
            if (!$po->perusahaan_id) {
                throw $this->galat('PO belum memiliki badan usaha.');
            }
            if (!$po->tanggal_po) {
                $po->tanggal_po = now()->toDateString();
            }
            if ($po->estimasi_tiba && $po->estimasi_tiba->lt($po->tanggal_po)) {
                throw $this->galat('Estimasi tiba tidak boleh sebelum tanggal PO.');
            }

            $this->budget->tegakkan($this->budget->cekPo($po), $po, 'PO ' . $po->nomor_po, $user);

            $po->update([
                'status' => PesananPembelian::DITERBITKAN,
                'diterbitkan_at' => now(),
                'diterbitkan_oleh' => $user->id,
            ]);

            foreach ($po->items as $baris) {
                HargaSupplierHistory::query()->create([
                    'pemasok_id' => $po->pemasok_id,
                    'produk_id' => $baris->produk_id,
                    'perusahaan_id' => $po->perusahaan_id,
                    'pesanan_pembelian_id' => $po->id,
                    'tanggal' => $po->tanggal_po,
                    'qty' => $baris->qty,
                    'satuan' => $baris->satuan,
                    'harga' => $baris->harga,
                    'nomor_po' => $po->nomor_po,
                    'sumber' => 'PO',
                ]);
            }

            AuditLog::catat($po, 'terbitkan', ['status' => PesananPembelian::DRAFT], ['status' => $po->status, 'grand_total' => $po->grand_total], null, $user);
            $this->beritahuPemohon($po, 'PO diterbitkan', "PO {$po->nomor_po} untuk {$po->pemasok->nama} sudah diterbitkan.");

            return $po->refresh();
        });
    }

    public function batalkan(PesananPembelian $po, string $alasan, User $user): PesananPembelian
    {
        if (trim($alasan) === '') {
            throw $this->galat('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($po, $alasan, $user) {
            $po = PesananPembelian::query()->with('items')->lockForUpdate()->findOrFail($po->id);

            if (!$po->bisaDibatalkan()) {
                throw $this->galat('PO ini tidak bisa dibatalkan (sudah ada penerimaan, ditutup, atau sudah dibatalkan).');
            }

            $this->lepasReservasi($po);
            $sebelum = ['status' => $po->status];
            $po->update(['status' => PesananPembelian::DIBATALKAN, 'dibatalkan_at' => now(), 'alasan_batal' => $alasan]);
            HargaSupplierHistory::query()->where('pesanan_pembelian_id', $po->id)->delete();

            AuditLog::catat($po, 'batalkan', $sebelum, ['status' => $po->status], $alasan, $user);
            if ($sebelum['status'] === PesananPembelian::DITERBITKAN) {
                $this->beritahuPemohon($po, 'PO dibatalkan', "PO {$po->nomor_po} dibatalkan: {$alasan}");
            }

            return $po->refresh();
        });
    }

    /** Revisi PO terbit: PO lama dibatalkan dan salinannya menjadi draft versi berikutnya (nomor + suffix -R). */
    public function revisi(PesananPembelian $po, User $user): PesananPembelian
    {
        return DB::transaction(function () use ($po, $user) {
            $po = PesananPembelian::query()->with('items')->lockForUpdate()->findOrFail($po->id);
            if ($po->status !== PesananPembelian::DITERBITKAN || $po->penerimaan()->exists()) {
                throw $this->galat('Hanya PO terbit yang belum ada penerimaan yang bisa direvisi.');
            }

            $versi = $po->versi + 1;
            $nomorDasar = preg_replace('/-R\d+$/', '', $po->nomor_po);
            $baru = $po->replicate([
                'nomor_po', 'status', 'diterbitkan_at', 'diterbitkan_oleh', 'dibatalkan_at', 'alasan_batal', 'versi', 'po_sebelumnya_id',
            ]);
            $baru->fill([
                'nomor_po' => "{$nomorDasar}-R{$versi}",
                'status' => PesananPembelian::DRAFT,
                'versi' => $versi,
                'po_sebelumnya_id' => $po->id,
                'dibuat_oleh' => $user->id,
            ]);

            $this->batalkan($po, "Direvisi menjadi {$baru->nomor_po}", $user);
            $baru->save();

            foreach ($po->items as $baris) {
                $item = PermintaanBarangItem::query()->lockForUpdate()->find($baris->permintaan_barang_item_id);
                $salinan = $baris->replicate(['pesanan_pembelian_id']);
                $baru->items()->save($salinan);
                $item?->increment('qty_po', (float) $baris->qty);
            }

            $this->hitungTotal($baru);
            foreach (PermintaanBarang::query()->whereIn('id', $po->items->map(fn ($i) => $i->itemPr?->permintaan_barang_id)->filter()->unique())->get() as $pr) {
                $this->sinkronStatusPr($pr);
            }

            AuditLog::catat($baru, 'revisi', ['po_sebelumnya' => $po->nomor_po], ['versi' => $versi], null, $user);

            return $baru->refresh();
        });
    }

    /** Hitung ulang status PR dari qty per baris (DISETUJUI / SEBAGIAN_PO / SELESAI_PO). */
    public function sinkronStatusPr(PermintaanBarang $pr): void
    {
        if (!in_array($pr->status, [PermintaanBarang::STATUS_DISETUJUI, PermintaanBarang::STATUS_SEBAGIAN_PO, PermintaanBarang::STATUS_SELESAI_PO], true)) {
            return;
        }

        $items = $pr->items()->get()->filter(fn ($i) => $i->qtyEfektif() > 0);
        if ($items->isEmpty()) {
            return;
        }

        $semua = $items->every(fn ($i) => (float) $i->qty_po + self::TOLERANSI >= $i->qtyEfektif());
        $sebagian = $items->contains(fn ($i) => (float) $i->qty_po > 0);

        $status = $semua ? PermintaanBarang::STATUS_SELESAI_PO
            : ($sebagian ? PermintaanBarang::STATUS_SEBAGIAN_PO : PermintaanBarang::STATUS_DISETUJUI);

        if ($status !== $pr->status) {
            $pr->update(['status' => $status]);
        }
    }

    private function lepasReservasi(PesananPembelian $po): void
    {
        $prIds = [];
        foreach ($po->items as $baris) {
            $item = PermintaanBarangItem::query()->lockForUpdate()->find($baris->permintaan_barang_item_id);
            if ($item) {
                $item->update(['qty_po' => max((float) $item->qty_po - (float) $baris->qty, 0)]);
                $prIds[] = $item->permintaan_barang_id;
            }
        }
        foreach (PermintaanBarang::query()->whereIn('id', array_unique($prIds))->get() as $pr) {
            $this->sinkronStatusPr($pr);
        }
    }

    private function beritahuPemohon(PesananPembelian $po, string $judul, string $pesan): void
    {
        $po->loadMissing('items.itemPr.permintaanBarang');
        $pemohon = $po->items->map(fn ($i) => $i->itemPr?->permintaanBarang?->dibuat_oleh)->filter()->unique();
        foreach (User::query()->whereIn('id', $pemohon)->get() as $user) {
            $user->notify(new ProcurementNotification($judul, $pesan, route('procurement.po.show', $po->id), $po->id));
        }
    }

    private function bolehAksesCabang(User $user, int $cabangId): bool
    {
        if ($user->isSuperAdmin() || $user->hasPermission('procurement.pr.read_all')) {
            return true;
        }
        $ids = $user->cabang()->pluck('cabang.id')->map(fn ($id) => (int) $id)->all();

        return empty($ids) || in_array($cabangId, $ids, true);
    }

    private function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['po' => $pesan]);
    }
}
