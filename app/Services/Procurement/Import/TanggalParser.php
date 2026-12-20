<?php

namespace App\Services\Procurement\Import;

use Carbon\Carbon;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;

/**
 * Parser tanggal toleran untuk spreadsheet campuran.
 * Mendukung: objek tanggal, serial Excel, dd/mm/yyyy, d/m (tahun dari default), yyyy-mm-dd, dd-mm-yy,
 * dan teks bulan Indonesia/Inggris ("4 Mei 2026", "4-Mei-26", "4 Mei").
 * Hasil: ['tanggal' => ?Carbon, 'ambigu' => bool, 'catatan' => ?string].
 */
class TanggalParser
{
    private const BULAN = [
        'januari' => 1, 'jan' => 1, 'january' => 1, 'februari' => 2, 'feb' => 2, 'pebruari' => 2, 'february' => 2,
        'maret' => 3, 'mar' => 3, 'march' => 3, 'april' => 4, 'apr' => 4, 'mei' => 5, 'may' => 5, 'juni' => 6, 'jun' => 6, 'june' => 6,
        'juli' => 7, 'jul' => 7, 'july' => 7, 'agustus' => 8, 'agu' => 8, 'agt' => 8, 'ags' => 8, 'aug' => 8, 'august' => 8,
        'september' => 9, 'sep' => 9, 'sept' => 9, 'oktober' => 10, 'okt' => 10, 'oct' => 10, 'october' => 10,
        'november' => 11, 'nov' => 11, 'nopember' => 11, 'desember' => 12, 'des' => 12, 'dec' => 12, 'december' => 12,
    ];

    public function parse(mixed $nilai, int $tahunDefault): array
    {
        if ($nilai instanceof DateTimeInterface) {
            return $this->ok(Carbon::instance($nilai)->startOfDay());
        }
        if ($nilai === null || trim((string) $nilai) === '') {
            return $this->gagal('Tanggal kosong.');
        }

        $teks = trim((string) $nilai);

        // Serial Excel (mis. 46143 atau 46143.0).
        if (preg_match('/^\d{5}(\.\d+)?$/', $teks) && (float) $teks >= 20000 && (float) $teks <= 80000) {
            return $this->ok(Carbon::instance(XlsDate::excelToDateTimeObject((float) $teks))->startOfDay(), 'Serial Excel dikonversi.');
        }

        $teks = preg_replace('/^(senin|selasa|rabu|kamis|jumat|jum\'at|sabtu|minggu|ahad)[,\s]+/i', '', mb_strtolower($teks));
        $teks = trim($teks);

        // "4 mei 2026", "4-mei-26", "4 mei"
        if (preg_match('/^(\d{1,2})[\s\-\/\.]+([a-z]+)\.?(?:[\s\-\/\.,]+(\d{2,4}))?$/u', $teks, $m) && isset(self::BULAN[$m[2]])) {
            $tahun = isset($m[3]) ? $this->tahun($m[3]) : $tahunDefault;

            return $this->susun($tahun, self::BULAN[$m[2]], (int) $m[1], false, isset($m[3]) ? null : "Tahun tidak tertulis, diasumsikan {$tahunDefault}.");
        }

        // yyyy-mm-dd / yyyy/mm/dd
        if (preg_match('/^(\d{4})[\-\/\.](\d{1,2})[\-\/\.](\d{1,2})$/', $teks, $m)) {
            return $this->susun((int) $m[1], (int) $m[2], (int) $m[3], false);
        }

        // dd/mm/yyyy, dd-mm-yy, d/m
        if (preg_match('/^(\d{1,2})[\-\/\.](\d{1,2})(?:[\-\/\.](\d{2,4}))?$/', $teks, $m)) {
            $a = (int) $m[1];
            $b = (int) $m[2];
            $tahun = isset($m[3]) ? $this->tahun($m[3]) : $tahunDefault;
            $catatan = isset($m[3]) ? null : "Tahun tidak tertulis, diasumsikan {$tahunDefault}.";

            if ($b > 12 && $a <= 12) { // jelas format bulan/hari
                return $this->susun($tahun, $a, $b, false, trim('Dibaca sebagai bulan/hari. ' . $catatan));
            }

            // Konvensi Indonesia dd/mm; ambigu bila keduanya ≤ 12 dan berbeda (bisa saja bulan/hari).
            return $this->susun($tahun, $b, $a, $a <= 12 && $b <= 12 && $a !== $b, $catatan);
        }

        return $this->gagal("Format tanggal \"{$nilai}\" tidak dikenali.");
    }

    private function tahun(string $t): int
    {
        return strlen($t) <= 2 ? 2000 + (int) $t : (int) $t;
    }

    private function susun(int $tahun, int $bulan, int $hari, bool $ambigu, ?string $catatan = null): array
    {
        if ($tahun < 2000 || $tahun > 2100 || !checkdate($bulan, $hari, $tahun)) {
            return $this->gagal('Tanggal tidak valid.');
        }

        return $this->ok(Carbon::create($tahun, $bulan, $hari)->startOfDay(), $catatan, $ambigu ? 'Ambigu (dd/mm atau mm/dd) — diasumsikan dd/mm, mohon dicek.' : null);
    }

    private function ok(Carbon $t, ?string $catatan = null, ?string $ambigu = null): array
    {
        return ['tanggal' => $t, 'ambigu' => $ambigu !== null, 'catatan' => $ambigu ?? $catatan];
    }

    private function gagal(string $pesan): array
    {
        return ['tanggal' => null, 'ambigu' => false, 'catatan' => $pesan];
    }
}
