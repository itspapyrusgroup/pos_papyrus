<?php

use App\Services\Procurement\Import\ImportService;
use App\Services\Procurement\Import\TanggalParser;

function tgl(mixed $v, int $tahun = 2026): array
{
    $r = (new TanggalParser())->parse($v, $tahun);

    return [$r['tanggal']?->toDateString(), $r['ambigu']];
}

it('mem-parse berbagai format tanggal', function () {
    expect(tgl('15/05/2026'))->toBe(['2026-05-15', false])        // hari > 12: jelas dd/mm
        ->and(tgl('04/05/2026'))->toBe(['2026-05-04', true])      // ambigu, diasumsikan dd/mm
        ->and(tgl('05/23/2026'))->toBe(['2026-05-23', false])     // jelas bulan/hari
        ->and(tgl('4/5'))->toBe(['2026-05-04', true])             // d/m tanpa tahun
        ->and(tgl('15/5'))->toBe(['2026-05-15', false])
        ->and(tgl('4 Mei 2026'))->toBe(['2026-05-04', false])
        ->and(tgl('4-Agu-26'))->toBe(['2026-08-04', false])
        ->and(tgl('12 Desember'))->toBe(['2026-12-12', false])
        ->and(tgl('Senin, 4 Mei 2026'))->toBe(['2026-05-04', false])
        ->and(tgl('2026-05-04'))->toBe(['2026-05-04', false])
        ->and(tgl('15-05-26'))->toBe(['2026-05-15', false])
        ->and(tgl('01/01/2026'))->toBe(['2026-01-01', false])     // hari = bulan: tidak ambigu
        ->and(tgl(46146))->toBe(['2026-05-04', false])            // serial Excel
        ->and(tgl('46146'))->toBe(['2026-05-04', false])
        ->and(tgl(new DateTime('2026-05-04 13:00')))->toBe(['2026-05-04', false]);
});

it('menolak tanggal tidak valid atau kosong', function () {
    foreach (['', null, 'kemarin', '31/02/2026', '32/01/2026', '15/13/2026', '15/05/1899'] as $v) {
        expect(tgl($v)[0])->toBeNull();
    }
});

it('menyamakan nama supplier yang mirip', function () {
    expect(ImportService::kunciNama('SHOOPEE'))->toBe(ImportService::kunciNama('Shopee'))
        ->and(ImportService::kunciNama('PT. Baru Jaya'))->toBe(ImportService::kunciNama('baru jaya'))
        ->and(ImportService::kunciNama('Toko Maju'))->toBe(ImportService::kunciNama('MAJU'))
        ->and(ImportService::kunciNama('Perdana'))->not->toBe(ImportService::kunciNama('Interdelta'));
});
