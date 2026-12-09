<?php

namespace App\Services\Procurement;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Penomoran dokumen aman dari race condition: counter per (jenis, badan usaha, periode)
 * dikunci dengan lockForUpdate di dalam transaksi.
 */
class NomorDokumenService
{
    /** Format PR: PR-YYMM-#### (counter reset tiap bulan). */
    public function nomorPr(?\DateTimeInterface $tanggal = null): string
    {
        $tanggal ??= now();
        $periode = $tanggal->format('ym');
        $urut = $this->berikutnya('PR', null, $periode);

        return sprintf('PR-%s-%04d', $periode, $urut);
    }

    public function berikutnya(string $jenis, ?int $perusahaanId, string $periode): int
    {
        return DB::transaction(function () use ($jenis, $perusahaanId, $periode) {
            $kunci = ['jenis' => $jenis, 'perusahaan_id' => $perusahaanId ?? 0, 'periode' => $periode];

            $row = DB::table('nomor_dokumen')->where($kunci)->lockForUpdate()->first();

            if (!$row) {
                try {
                    DB::table('nomor_dokumen')->insert($kunci + ['terakhir' => 0, 'created_at' => now(), 'updated_at' => now()]);
                } catch (QueryException) {
                    // Request lain menyisipkan baris yang sama lebih dulu; lanjut ke lock di bawah.
                }
                $row = DB::table('nomor_dokumen')->where($kunci)->lockForUpdate()->first();
            }

            $urut = (int) $row->terakhir + 1;
            DB::table('nomor_dokumen')->where('id', $row->id)->update(['terakhir' => $urut, 'updated_at' => now()]);

            return $urut;
        });
    }
}
