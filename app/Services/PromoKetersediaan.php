<?php

namespace App\Services;

use App\Models\VoucherPromosi;
use Carbon\Carbon;

class PromoKetersediaan
{
    /**
     * Daftar SEMUA voucher aktif beserta status kelayakan dan alasannya.
     * Voucher tidak layak tidak disembunyikan, supaya kasir tahu persis
     * kenapa sebuah kode voucher tidak bisa dipakai.
     *
     * @return array<int, array<string, mixed>>
     */
    public function voucherEntries(int $cabangId, float $subtotal, Carbon $tanggal, array $items = []): array
    {
        $hariKe = (int) $tanggal->dayOfWeekIso;
        $hariIni = $tanggal->toDateString();
        $hariAktual = now()->toDateString();

        return VoucherPromosi::query()
            ->with(['cabangs:id', 'produks:id', 'pakets:id'])
            ->where('status', true)
            ->orderByDesc('id')
            ->get()
            ->map(function (VoucherPromosi $item) use ($cabangId, $subtotal, $tanggal, $hariKe, $hariIni, $hariAktual, $items) {
                $alasan = [];

                $mulai = $item->aktif_mulai?->toDateString();
                $sampai = $item->aktif_sampai?->toDateString();
                if ($mulai === null || $sampai === null) {
                    $alasan[] = 'tanggal masa aktif belum ditetapkan';
                } elseif ($hariIni < $mulai) {
                    $alasan[] = 'masa aktif mulai ' . Carbon::parse($mulai)->format('d/m/Y');
                } elseif ($hariIni > $sampai) {
                    $alasan[] = 'masa aktif berakhir ' . Carbon::parse($sampai)->format('d/m/Y');
                }
                if ($mulai !== null && $sampai !== null && ($hariAktual < $mulai || $hariAktual > $sampai)) {
                    $alasan[] = $hariAktual < $mulai
                        ? 'voucher belum aktif sampai ' . Carbon::parse($mulai)->format('d/m/Y')
                        : 'masa aktif voucher telah berakhir';
                }

                if (!$this->jamAktif($item, $tanggal)) {
                    $alasan[] = 'di luar jam aktif (' . substr((string) $item->jam_mulai, 0, 5) . '–' . substr((string) $item->jam_sampai, 0, 5) . ')';
                }

                $hariAktif = $item->hari_aktif;
                if (is_array($hariAktif) && $hariAktif !== [] && !in_array($hariKe, array_map('intval', $hariAktif), true)) {
                    $alasan[] = 'hari ini bukan hari aktif voucher';
                }

                if (!$this->cabangSesuai($item, $cabangId)) {
                    $alasan[] = 'cabang tidak sesuai';
                }

                if ($item->kuota !== null && (int) $item->terpakai >= (int) $item->kuota) {
                    $alasan[] = 'kuota habis (' . (int) $item->terpakai . '/' . (int) $item->kuota . ')';
                }

                $minimum = (float) ($item->minimum_pembelian ?? 0);
                if ($subtotal < $minimum) {
                    $alasan[] = 'minimum pembelian Rp ' . number_format($minimum, 0, ',', '.');
                }

                $produkIds = $item->produks->pluck('id')->map(fn ($id) => (int) $id)->all();
                $paketIds = $item->pakets->pluck('id')->map(fn ($id) => (int) $id)->all();
                $adaBatasan = !empty($produkIds) || !empty($paketIds);
                $subtotalAcuan = $adaBatasan
                    ? $this->eligibleItemSubtotal($items, $produkIds, $paketIds)
                    : $subtotal;
                if ($adaBatasan && $subtotalAcuan <= 0) {
                    if (!empty($produkIds) && !empty($paketIds)) {
                        $alasan[] = 'tidak ada produk/paket yang termasuk dalam voucher';
                    } elseif (!empty($produkIds)) {
                        $alasan[] = 'tidak ada produk yang termasuk dalam voucher';
                    } else {
                        $alasan[] = 'tidak ada paket yang termasuk dalam voucher';
                    }
                }
                $diskon = $item->hitungDiskon($subtotalAcuan);

                if (empty($alasan) && $diskon <= 0) {
                    $alasan[] = 'nilai diskon nihil untuk subtotal saat ini';
                }

                return [
                    'kode' => $item->kode,
                    'nama' => $item->nama,
                    'sumber' => 'VOUCHER',
                    'tipe_diskon' => $item->tipe_diskon,
                    'nilai_diskon' => (float) $item->nilai_diskon,
                    'maksimum_diskon' => $item->maksimum_diskon !== null ? (float) $item->maksimum_diskon : null,
                    'produk_ids' => $produkIds,
                    'paket_ids' => $paketIds,
                    'diskon_hitung' => $diskon,
                    'minimum_pembelian' => $minimum,
                    'layak' => empty($alasan),
                    'alasan' => implode('; ', $alasan),
                ];
            })
            // Voucher layak ditampilkan lebih dulu supaya daftar mudah dibaca kasir.
            ->sortByDesc(fn (array $entry) => $entry['layak'] ? 1 : 0)
            ->values()
            ->all();
    }

    private function eligibleItemSubtotal(array $items, array $produkIds, array $paketIds): float
    {
        if (empty($items)) {
            return 0.0;
        }

        $allowedProduk = array_flip(array_map('intval', $produkIds));
        $allowedPaket = array_flip(array_map('intval', $paketIds));
        $total = 0.0;
        foreach ($items as $item) {
            $jenis = $item['jenis_item'] ?? null;
            if ($jenis === 'PRODUK') {
                $produkId = (int) ($item['produk_id'] ?? 0);
                if ($produkId > 0 && isset($allowedProduk[$produkId])) {
                    $total += max((float) ($item['subtotal'] ?? 0), 0);
                }
            } elseif ($jenis === 'PAKET') {
                $paketId = (int) ($item['paket_id'] ?? 0);
                if ($paketId > 0 && isset($allowedPaket[$paketId])) {
                    $total += max((float) ($item['subtotal'] ?? 0), 0);
                }
            }
        }

        return round($total, 2);
    }

    /**
     * Semantik identik dengan isPromoAktifPadaJam() di controller POS
     * agar daftar dan validasi saat simpan tidak berbeda keputusan.
     */
    private function jamAktif(VoucherPromosi $item, Carbon $tanggal): bool
    {
        if ((bool) ($item->aktif_24_jam ?? false)) {
            return true;
        }

        $jamMulai = (string) ($item->jam_mulai ?? '');
        $jamSampai = (string) ($item->jam_sampai ?? '');
        if ($jamMulai === '' || $jamSampai === '') {
            return true;
        }

        $current = $tanggal->format('H:i:s');
        if ($jamMulai <= $jamSampai) {
            return $current >= $jamMulai && $current <= $jamSampai;
        }

        return $current >= $jamMulai || $current <= $jamSampai;
    }

    private function cabangSesuai(VoucherPromosi $item, int $cabangId): bool
    {
        $cabangValid = $item->cabangs->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (!empty($cabangValid)) {
            return in_array($cabangId, $cabangValid, true);
        }
        if (!empty($item->cabang_id) && (int) $item->cabang_id !== $cabangId) {
            return false;
        }

        return true;
    }
}
