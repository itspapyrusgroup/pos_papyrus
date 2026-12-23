<?php

namespace App\Services\Procurement;

use App\Models\AuditLog;
use App\Models\Distribusi;
use App\Models\DistribusiItem;
use App\Models\PermintaanBarang;
use App\Models\PermintaanBarangItem;
use App\Models\User;
use App\Notifications\ProcurementNotification;
use App\Services\StokService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Distribusi barang dari gudang ke cabang/pemohon dengan referensi PR.
 *
 * Alur: DRAFT → DIKIRIM (stok keluar dari gudang) → DITERIMA (pemohon konfirmasi; stok masuk ke cabang tujuan).
 * Selisih (kirim − diterima) dikembalikan ke stok gudang. Bila gudang = cabang tujuan tidak ada mutasi stok, hanya konfirmasi.
 */
class DistribusiService
{
    public function __construct(private StokService $stok, private NomorDokumenService $nomor)
    {
    }

    /** Qty baris PR yang masih bisa didistribusikan: sudah diterima (GR) − sudah terdistribusi − yang sedang dalam distribusi aktif. */
    public function sisaDistribusi(PermintaanBarangItem $item): float
    {
        $aktif = (float) DistribusiItem::query()
            ->where('permintaan_barang_item_id', $item->id)
            ->whereHas('distribusi', fn ($q) => $q->whereIn('status', [Distribusi::DRAFT, Distribusi::DIKIRIM]))
            ->sum('qty_kirim');

        return max(round((float) $item->qty_diterima - (float) $item->qty_didistribusi - $aktif, 2), 0);
    }

    /**
     * @param array<int, float|string> $qtyPerItem id baris PR => qty
     */
    public function buat(PermintaanBarang $pr, int $gudangId, int $tujuanId, array $qtyPerItem, ?string $catatan, User $user): Distribusi
    {
        return DB::transaction(function () use ($pr, $gudangId, $tujuanId, $qtyPerItem, $catatan, $user) {
            $pr = PermintaanBarang::query()->lockForUpdate()->findOrFail($pr->id);
            if (!in_array($pr->status, [PermintaanBarang::STATUS_SEBAGIAN_PO, PermintaanBarang::STATUS_SELESAI_PO], true)) {
                throw $this->galat('Distribusi hanya untuk PR yang sudah di-PO dan barangnya diterima.');
            }

            $baris = [];
            foreach ($qtyPerItem as $itemId => $qty) {
                $qty = round((float) $qty, 2);
                if ($qty <= 0) {
                    continue;
                }
                $item = PermintaanBarangItem::query()->where('permintaan_barang_id', $pr->id)->lockForUpdate()->find((int) $itemId);
                if (!$item || !$item->produk_id) {
                    throw $this->galat('Baris PR tidak valid.');
                }
                if ((float) $item->qty_diterima <= 0) {
                    throw $this->galat("{$item->namaTampil()} belum diterima via GR. Distribusi hanya bisa dibuat setelah barang diterima.");
                }
                if ($qty > $this->sisaDistribusi($item) + PurchaseOrderService::TOLERANSI) {
                    throw $this->galat("Qty {$item->namaTampil()} melebihi yang tersedia untuk didistribusikan ({$this->sisaDistribusi($item)}).");
                }
                $baris[] = [$item, $qty];
            }
            if ($baris === []) {
                throw $this->galat('Isi qty distribusi minimal pada satu baris.');
            }

            $periode = now()->format('ym');
            $d = Distribusi::query()->create([
                'nomor' => sprintf('DST-%s-%04d', $periode, $this->nomor->berikutnya('DST', null, $periode)),
                'permintaan_barang_id' => $pr->id,
                'gudang_id' => $gudangId,
                'cabang_tujuan_id' => $tujuanId,
                'departemen_id' => $pr->departemen_id,
                'tanggal' => today(),
                'status' => Distribusi::DRAFT,
                'dibuat_oleh' => $user->id,
                'catatan' => $catatan,
            ]);
            foreach ($baris as [$item, $qty]) {
                $d->items()->create(['permintaan_barang_item_id' => $item->id, 'produk_id' => $item->produk_id, 'qty_kirim' => $qty]);
            }

            AuditLog::catat($d, 'buat', null, ['pr' => $pr->nomor_permintaan, 'baris' => count($baris)], null, $user);

            return $d->refresh();
        });
    }

    public function kirim(Distribusi $d, User $user): Distribusi
    {
        return DB::transaction(function () use ($d, $user) {
            $d = Distribusi::query()->with(['items', 'permintaanBarang'])->lockForUpdate()->findOrFail($d->id);
            if ($d->status !== Distribusi::DRAFT) {
                throw $this->galat('Hanya distribusi Draft yang bisa dikirim.');
            }

            if ($this->perluMutasi($d)) {
                foreach ($d->items as $it) {
                    $this->stok->keluar($it->produk_id, $d->gudang_id, (float) $it->qty_kirim, 'DISTRIBUSI', 'distribusi', $d->id, "Distribusi {$d->nomor} keluar dari gudang");
                }
            }

            $d->update(['status' => Distribusi::DIKIRIM, 'dikirim_oleh' => $user->id, 'dikirim_at' => now()]);
            AuditLog::catat($d, 'kirim', ['status' => Distribusi::DRAFT], ['status' => Distribusi::DIKIRIM], null, $user);

            if ($d->permintaanBarang?->dibuat_oleh) {
                User::query()->find($d->permintaanBarang->dibuat_oleh)?->notify(new ProcurementNotification(
                    'Barang dalam pengiriman', "Distribusi {$d->nomor} untuk {$d->permintaanBarang->nomor_permintaan} dikirim. Mohon konfirmasi saat barang tiba.",
                    route('procurement.distribusi.show', $d->id), $d->id
                ));
            }

            return $d->refresh();
        });
    }

    /**
     * @param array<int, array{qty_diterima: float|string, catatan?: ?string}> $konfirmasi dikunci per id baris distribusi
     */
    public function konfirmasi(Distribusi $d, array $konfirmasi, ?string $catatan, User $user): Distribusi
    {
        return DB::transaction(function () use ($d, $konfirmasi, $catatan, $user) {
            $d = Distribusi::query()->with(['items', 'permintaanBarang'])->lockForUpdate()->findOrFail($d->id);
            if ($d->status !== Distribusi::DIKIRIM) {
                throw $this->galat('Hanya distribusi berstatus Dikirim yang bisa dikonfirmasi.');
            }

            $mutasi = $this->perluMutasi($d);
            $itemIds = $d->items->pluck('permintaan_barang_item_id')->filter()->unique()->all();
            $itemPrs = $itemIds ? PermintaanBarangItem::query()->whereIn('id', $itemIds)->lockForUpdate()->get()->keyBy('id') : collect();
            foreach ($d->items as $it) {
                $in = $konfirmasi[$it->id] ?? null;
                if ($in === null || $in['qty_diterima'] === '' || $in['qty_diterima'] === null) {
                    throw $this->galat('Isi qty diterima untuk semua baris.');
                }
                $terima = round((float) $in['qty_diterima'], 2);
                $kirim = (float) $it->qty_kirim;
                if ($terima < 0 || $terima > $kirim + PurchaseOrderService::TOLERANSI) {
                    throw $this->galat('Qty diterima tidak boleh negatif atau melebihi qty dikirim.');
                }
                if ($terima < $kirim && trim((string) ($in['catatan'] ?? '')) === '') {
                    throw $this->galat('Beri catatan bila qty diterima kurang dari yang dikirim.');
                }

                $it->update(['qty_diterima' => $terima, 'catatan' => $in['catatan'] ?? null]);

                if ($mutasi) {
                    if ($terima > 0) {
                        $this->stok->masuk($it->produk_id, $d->cabang_tujuan_id, $terima, 'DISTRIBUSI', 'distribusi', $d->id, "Distribusi {$d->nomor} diterima");
                    }
                    if ($kirim - $terima > 0) {
                        $this->stok->masuk($it->produk_id, $d->gudang_id, round($kirim - $terima, 2), 'DISTRIBUSI', 'distribusi', $d->id, "Selisih distribusi {$d->nomor} kembali ke gudang");
                    }
                }
                if ($it->permintaan_barang_item_id && $terima > 0) {
                    ($itemPrs->get($it->permintaan_barang_item_id) ?? PermintaanBarangItem::query()->lockForUpdate()->find($it->permintaan_barang_item_id))
                        ?->increment('qty_didistribusi', $terima);
                }
            }

            $d->update(['status' => Distribusi::DITERIMA, 'dikonfirmasi_oleh' => $user->id, 'dikonfirmasi_at' => now(), 'catatan_konfirmasi' => $catatan]);
            if ($d->permintaanBarang) {
                $this->sinkronSelesai($d->permintaanBarang);
            }
            AuditLog::catat($d, 'konfirmasi', ['status' => Distribusi::DIKIRIM], ['status' => Distribusi::DITERIMA], $catatan, $user);

            return $d->refresh();
        });
    }

    public function batalkan(Distribusi $d, string $alasan, User $user): Distribusi
    {
        if (trim($alasan) === '') {
            throw $this->galat('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($d, $alasan, $user) {
            $d = Distribusi::query()->with('items')->lockForUpdate()->findOrFail($d->id);
            if (!in_array($d->status, [Distribusi::DRAFT, Distribusi::DIKIRIM], true)) {
                throw $this->galat('Distribusi ini tidak bisa dibatalkan.');
            }

            if ($d->status === Distribusi::DIKIRIM && $this->perluMutasi($d)) {
                foreach ($d->items as $it) {
                    $this->stok->masuk($it->produk_id, $d->gudang_id, (float) $it->qty_kirim, 'DISTRIBUSI', 'distribusi', $d->id, "Pembatalan distribusi {$d->nomor}");
                }
            }

            $sebelum = $d->status;
            $d->update(['status' => Distribusi::DIBATALKAN, 'alasan_batal' => $alasan]);
            AuditLog::catat($d, 'batalkan', ['status' => $sebelum], ['status' => Distribusi::DIBATALKAN], $alasan, $user);

            return $d->refresh();
        });
    }

    /** PR menjadi SELESAI bila semua barang yang disetujui sudah di-PO penuh dan terdistribusi. */
    public function sinkronSelesai(PermintaanBarang $pr): void
    {
        $pr->refresh();
        if ($pr->status !== PermintaanBarang::STATUS_SELESAI_PO) {
            return;
        }
        $items = $pr->items()->get()->filter(fn ($i) => $i->qtyEfektif() > 0);
        if ($items->isNotEmpty() && $items->every(fn ($i) => (float) $i->qty_didistribusi + PurchaseOrderService::TOLERANSI >= $i->qtyEfektif())) {
            $pr->update(['status' => PermintaanBarang::STATUS_SELESAI]);
            if ($pr->dibuat_oleh) {
                User::query()->find($pr->dibuat_oleh)?->notify(new ProcurementNotification(
                    'PR selesai', "{$pr->nomor_permintaan}: seluruh barang sudah diterima.", route('procurement.pr.show', $pr->id), $pr->id
                ));
            }
        }
    }

    private function perluMutasi(Distribusi $d): bool
    {
        return $d->gudang_id !== $d->cabang_tujuan_id;
    }

    private function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['distribusi' => $pesan]);
    }
}
