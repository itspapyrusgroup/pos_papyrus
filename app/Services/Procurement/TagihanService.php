<?php

namespace App\Services\Procurement;

use App\Models\AuditLog;
use App\Models\FakturPembelian;
use App\Models\FakturPembelianItem;
use App\Models\PembayaranPembelian;
use App\Models\PesananPembelian;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tagihan supplier (hutang): faktur dari PO dengan pencocokan 3 arah (PO ↔ barang diterima ↔ faktur),
 * pembayaran (tidak boleh melebihi sisa), dan pembatalan (void) yang meninggalkan jejak — tidak ada hapus permanen.
 */
class TagihanService
{
    public function __construct(private NomorDokumenService $nomor)
    {
    }

    /**
     * Per produk pada PO: diterima (lolos QC, bersih dari GR batal) − retur = layak ditagih; dikurangi yang sudah difakturkan.
     *
     * @return Collection<int, array{produk_id:int,nama:string,satuan:?string,diterima:float,retur:float,difaktur:float,sisa:float,harga_po:float}>
     */
    public function sisaTagih(PesananPembelian $po): Collection
    {
        $po->loadMissing('items.produk');
        $diterima = DB::table('penerimaan_barang_item as i')->join('penerimaan_barang as g', 'g.id', '=', 'i.penerimaan_barang_id')
            ->where('g.pesanan_pembelian_id', $po->id)->where('g.status', 'POSTED')
            ->groupBy('i.produk_id')->selectRaw('i.produk_id, SUM(i.qty_terima) q')->pluck('q', 'produk_id');
        $retur = DB::table('retur_pembelian_item as i')->join('retur_pembelian as r', 'r.id', '=', 'i.retur_pembelian_id')
            ->where('r.pesanan_pembelian_id', $po->id)->whereNull('r.dibatalkan_at')
            ->groupBy('i.produk_id')->selectRaw('i.produk_id, SUM(i.qty) q')->pluck('q', 'produk_id');
        $difaktur = DB::table('faktur_pembelian_item as i')->join('faktur_pembelian as f', 'f.id', '=', 'i.faktur_pembelian_id')
            ->where('f.pesanan_pembelian_id', $po->id)->whereNull('f.dibatalkan_at')
            ->groupBy('i.produk_id')->selectRaw('i.produk_id, SUM(i.qty) q')->pluck('q', 'produk_id');

        return $po->items->groupBy('produk_id')->map(function (Collection $baris, $produkId) use ($diterima, $retur, $difaktur) {
            $qtyPo = (float) $baris->sum('qty');
            $nilai = (float) $baris->sum(fn ($b) => (float) $b->qty * (float) $b->harga);
            $d = round((float) ($diterima[$produkId] ?? 0), 2);
            $r = round((float) ($retur[$produkId] ?? 0), 2);
            $f = round((float) ($difaktur[$produkId] ?? 0), 2);

            return [
                'produk_id' => (int) $produkId,
                'nama' => (string) ($baris->first()->produk?->nama ?? '-'),
                'satuan' => $baris->first()->satuan,
                'diterima' => $d,
                'retur' => $r,
                'difaktur' => $f,
                'sisa' => max(round($d - $r - $f, 2), 0),
                'harga_po' => $qtyPo > 0 ? round($nilai / $qtyPo, 2) : 0.0,
            ];
        })->values();
    }

    /**
     * @param array{tanggal_faktur:string,jatuh_tempo?:?string,nomor_faktur_supplier?:?string,alasan_selisih?:?string,catatan?:?string} $header
     * @param array<int,array{qty:float|string,harga:float|string}> $baris dikunci per produk_id
     */
    public function buatFaktur(PesananPembelian $po, array $header, array $baris, User $user): FakturPembelian
    {
        return DB::transaction(function () use ($po, $header, $baris, $user) {
            $po = PesananPembelian::query()->with(['items.produk', 'pemasok'])->lockForUpdate()->findOrFail($po->id);
            if (in_array($po->status, [PesananPembelian::DRAFT, PesananPembelian::DIBATALKAN], true)) {
                throw $this->galat('Faktur hanya bisa dibuat untuk PO yang sudah diterbitkan.');
            }
            if (!$po->penerimaan()->where('status', 'POSTED')->exists()) {
                throw $this->galat('Faktur hanya bisa dibuat setelah ada barang yang diterima (GR diposting).');
            }

            $nomorSupplier = trim((string) ($header['nomor_faktur_supplier'] ?? '')) ?: null;
            if ($nomorSupplier && FakturPembelian::query()->where('pemasok_id', $po->pemasok_id)->whereNull('dibatalkan_at')
                ->where('nomor_faktur_supplier', $nomorSupplier)->exists()) {
                throw $this->galat("No. faktur supplier {$nomorSupplier} sudah tercatat untuk vendor ini (kemungkinan faktur ganda).");
            }

            $sisa = $this->sisaTagih($po)->keyBy('produk_id');
            $toleransi = (float) config('procurement.toleransi_selisih_harga_persen', 2);
            $total = 0.0;
            $baru = [];
            $adaSelisih = false;

            foreach ($baris as $produkId => $in) {
                $qty = round((float) ($in['qty'] ?? 0), 2);
                if ($qty <= 0) {
                    continue;
                }
                $r = $sisa->get((int) $produkId);
                if (!$r) {
                    throw $this->galat('Barang yang ditagih tidak ada di PO ini.');
                }
                if ($qty > $r['sisa'] + 0.001) {
                    throw $this->galat("Qty tagihan {$r['nama']} ({$qty}) melebihi barang yang diterima dan belum difakturkan ({$r['sisa']}).");
                }
                $harga = round((float) ($in['harga'] ?? 0), 2);
                if ($harga < 0) {
                    throw $this->galat("Harga {$r['nama']} tidak valid.");
                }
                if ($r['harga_po'] > 0 && abs($harga - $r['harga_po']) / $r['harga_po'] * 100 > $toleransi) {
                    $adaSelisih = true;
                }
                $subtotal = round($qty * $harga, 2);
                $total += $subtotal;
                $baru[] = ['produk_id' => (int) $produkId, 'qty' => $qty, 'harga' => $harga, 'subtotal' => $subtotal];
            }

            if (!$baru) {
                throw $this->galat('Isi minimal satu barang dengan qty tagihan lebih dari 0.');
            }
            if ($adaSelisih && trim((string) ($header['alasan_selisih'] ?? '')) === '') {
                throw $this->galat("Harga faktur berbeda lebih dari {$toleransi}% dari harga PO. Isi alasan selisih harga.");
            }

            $tanggal = \Carbon\Carbon::parse($header['tanggal_faktur']);
            $tempo = !empty($header['jatuh_tempo']) ? \Carbon\Carbon::parse($header['jatuh_tempo'])
                : ($po->pemasok?->credit_terms_hari ? $tanggal->copy()->addDays((int) $po->pemasok->credit_terms_hari) : null);

            $faktur = FakturPembelian::query()->create([
                'nomor_faktur' => sprintf('FPB-%s-%04d', $tanggal->format('ym'), $this->nomor->berikutnya('FPB', null, $tanggal->format('ym'))),
                'nomor_faktur_supplier' => $nomorSupplier,
                'pesanan_pembelian_id' => $po->id,
                'pemasok_id' => $po->pemasok_id,
                'cabang_id' => $po->cabang_id,
                'tanggal_faktur' => $tanggal->toDateString(),
                'jatuh_tempo' => $tempo?->toDateString(),
                'total' => round($total, 2),
                'dibayar' => 0,
                'status' => 'DRAFT',
                'alasan_selisih' => $adaSelisih ? trim((string) $header['alasan_selisih']) : null,
                'dibuat_oleh' => $user->id,
                'catatan' => $header['catatan'] ?? null,
            ]);
            foreach ($baru as $b) {
                FakturPembelianItem::query()->create($b + ['faktur_pembelian_id' => $faktur->id]);
            }

            AuditLog::catat($faktur, 'buat', null, ['po' => $po->nomor_po, 'total' => $faktur->total, 'selisih_harga' => $adaSelisih], null, $user);

            return $faktur->refresh();
        });
    }

    /** @param array{tanggal_bayar:string,nominal:float|string,metode_pembayaran_id?:?int,referensi?:?string,catatan?:?string} $data */
    public function bayar(FakturPembelian $faktur, array $data, User $user): PembayaranPembelian
    {
        return DB::transaction(function () use ($faktur, $data, $user) {
            $faktur = FakturPembelian::query()->lockForUpdate()->findOrFail($faktur->id);
            if ($faktur->dibatalkan()) {
                throw $this->galat('Faktur ini sudah dibatalkan.');
            }
            $nominal = round((float) $data['nominal'], 2);
            $sisa = $faktur->sisa();
            if ($nominal <= 0) {
                throw $this->galat('Nominal pembayaran harus lebih dari 0.');
            }
            if ($nominal > $sisa + 0.001) {
                throw $this->galat('Nominal melebihi sisa tagihan (Rp ' . number_format($sisa, 0, ',', '.') . ').');
            }

            $tgl = \Carbon\Carbon::parse($data['tanggal_bayar']);
            $bayar = PembayaranPembelian::query()->create([
                'nomor_pembayaran' => sprintf('BYR-%s-%04d', $tgl->format('ym'), $this->nomor->berikutnya('BYR', null, $tgl->format('ym'))),
                'faktur_pembelian_id' => $faktur->id,
                'metode_pembayaran_id' => $data['metode_pembayaran_id'] ?? null,
                'tanggal_bayar' => $tgl->toDateString(),
                'nominal' => $nominal,
                'referensi' => $data['referensi'] ?? null,
                'dibuat_oleh' => $user->id,
                'catatan' => $data['catatan'] ?? null,
            ]);
            $this->segarkan($faktur);
            AuditLog::catat($faktur, 'bayar', null, ['pembayaran' => $bayar->nomor_pembayaran, 'nominal' => $nominal], null, $user);

            return $bayar;
        });
    }

    public function batalBayar(PembayaranPembelian $bayar, string $alasan, User $user): PembayaranPembelian
    {
        $this->wajibAlasan($alasan);

        return DB::transaction(function () use ($bayar, $alasan, $user) {
            $bayar = PembayaranPembelian::query()->lockForUpdate()->findOrFail($bayar->id);
            if ($bayar->dibatalkan()) {
                throw $this->galat('Pembayaran ini sudah dibatalkan.');
            }
            $faktur = FakturPembelian::query()->lockForUpdate()->findOrFail($bayar->faktur_pembelian_id);
            if ($faktur->dibatalkan()) {
                throw $this->galat('Faktur sudah dibatalkan; pembayarannya tidak bisa diubah.');
            }
            $bayar->update(['dibatalkan_at' => now(), 'dibatalkan_oleh' => $user->id, 'alasan_batal' => $alasan]);
            $this->segarkan($faktur);
            AuditLog::catat($faktur, 'batal_bayar', ['pembayaran' => $bayar->nomor_pembayaran, 'nominal' => (float) $bayar->nominal], null, $alasan, $user);

            return $bayar->refresh();
        });
    }

    public function batalFaktur(FakturPembelian $faktur, string $alasan, User $user): FakturPembelian
    {
        $this->wajibAlasan($alasan);

        return DB::transaction(function () use ($faktur, $alasan, $user) {
            $faktur = FakturPembelian::query()->lockForUpdate()->findOrFail($faktur->id);
            if ($faktur->dibatalkan()) {
                throw $this->galat('Faktur ini sudah dibatalkan.');
            }
            if ($faktur->pembayaran()->whereNull('dibatalkan_at')->exists()) {
                throw $this->galat('Batalkan dulu pembayaran faktur ini sebelum membatalkan fakturnya.');
            }
            $faktur->update(['dibatalkan_at' => now(), 'dibatalkan_oleh' => $user->id, 'alasan_batal' => $alasan]);
            AuditLog::catat($faktur, 'batalkan', ['status' => $faktur->status], ['status' => 'DIBATALKAN'], $alasan, $user);

            return $faktur->refresh();
        });
    }

    /** Hitung ulang dibayar & status dari pembayaran yang masih berlaku. */
    public function segarkan(FakturPembelian $faktur): void
    {
        if ($faktur->dibatalkan()) {
            return;
        }
        $dibayar = round((float) $faktur->pembayaran()->whereNull('dibatalkan_at')->sum('nominal'), 2);
        $status = $dibayar <= 0 ? 'DRAFT' : ($dibayar + 0.001 >= (float) $faktur->total ? 'PAID' : 'PARTIAL');
        $faktur->update(['dibayar' => $dibayar, 'status' => $status]);
    }

    /**
     * Hutang berjalan per vendor dengan umur hutang berdasarkan jatuh tempo.
     *
     * @return array{baris:Collection,total:array<string,float>}
     */
    public function hutang(?int $cabangId = null): array
    {
        $q = FakturPembelian::query()->with('pemasok:id,nama')->whereNull('dibatalkan_at')->whereColumn('total', '>', 'dibayar');
        if ($cabangId) {
            $q->where('cabang_id', $cabangId);
        }

        $bucket = function (FakturPembelian $f): string {
            if (!$f->jatuh_tempo || $f->jatuh_tempo->gte(today())) {
                return 'belum';
            }
            $hari = $f->jatuh_tempo->diffInDays(today());

            return $hari <= 30 ? 'd30' : ($hari <= 60 ? 'd60' : 'd60plus');
        };
        $nol = ['belum' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd60plus' => 0.0, 'total' => 0.0];

        $baris = $q->get()->groupBy('pemasok_id')->map(function (Collection $fs) use ($bucket, $nol) {
            $r = $nol + ['pemasok' => $fs->first()->pemasok?->nama ?? '-', 'jumlah' => $fs->count()];
            foreach ($fs as $f) {
                $r[$bucket($f)] += $f->sisa();
                $r['total'] += $f->sisa();
            }

            return $r;
        })->sortByDesc('total')->values();

        $total = $nol;
        foreach ($baris as $r) {
            foreach (array_keys($nol) as $k) {
                $total[$k] += $r[$k];
            }
        }

        return ['baris' => $baris, 'total' => $total];
    }

    private function wajibAlasan(string $alasan): void
    {
        if (trim($alasan) === '') {
            throw $this->galat('Alasan pembatalan wajib diisi.');
        }
    }

    private function galat(string $pesan): ValidationException
    {
        return ValidationException::withMessages(['tagihan' => $pesan]);
    }
}
