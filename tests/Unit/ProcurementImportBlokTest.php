<?php

use App\Services\Procurement\Import\ImportService;
use App\Services\Procurement\Import\MasterBarangImporter;
use App\Services\Procurement\Import\TanggalParser;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Berkas "perencanaan pembelian": header berulang per blok, baris TOTAL, supplier/tgl PO/no PO hanya di baris pertama PO. */
function berkasBlok(): string
{
    $wb = new Spreadsheet();
    $ws = $wb->getActiveSheet();
    $h = ['TGL PENGAJUAN', 'NAMA SUPPLIER', 'TGL PO', 'NO PO', 'NAMA BARANG', 'QTY', 'SATUAN', 'HARGA', 'KET', 'TOTAL', 'OUTLET', 'BADAN USAHA', 'KATEGORI : SUPPLIES / BAHAN BAKU'];
    $baris = [
        3 => $h,
        4 => ['14-07-2026', 'PT. RONADAMAR SEJAHTERA', 46363, '260712/1/CKU', 'LEM KAYU FOX', 20, 'KG', 363000, 'SUDAH PO', '=H4*#REF!', 'PRODUKSI', 'CAHAYA KASIH UTAMA', 'SUPPLIES'],
        5 => [null, 'ASEP FRAME', '14/07/2026', '260710/1/CKH', 'GANTUNGAN KECIL', 10, 'PACK', 45000, '', '', '', 'CAHAYA KASIH UTAMA', 'BAHAN BAKU'],
        6 => [null, null, null, null, 'SKUP 1CM', 5, 'PACK', 22500, '', '', '', 'CAHAYA KASIH UTAMA', 'BAHAN BAKU'],
        7 => [null, 'TOTAL :', null, null, null, null, null, null, null, '=SUM(J4:J6)'],
        9 => $h,
        10 => ['17-07-26', 'SAEatk', '16/07/2026', '260716/1/CWW', 'LAKBAN KUNING', 12, 'PCS', 8000, '', '', '', 'CAHAYA WARNA WARNI', 'SUPPLIES'],
        11 => [null, 'SAEatk', null, null, 'SELOTIF BENING', 24, 'PCS', 3500, '', '', '', 'CAHAYA WARNA WARNI', 'SUPPLIES'],
    ];
    foreach ($baris as $r => $isi) {
        foreach ($isi as $c => $v) {
            if ($v !== null) {
                $ws->setCellValue([$c + 1, $r], $v);
            }
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'blok') . '.xlsx';
    (new Xlsx($wb))->save($path);

    return $path;
}

test('format blok diratakan: header ulang dan TOTAL dibuang, sel kosong diisi dari atasnya', function () {
    $path = berkasBlok();
    $b = (new ImportService(new TanggalParser()))->baca($path);
    @unlink($path);

    expect($b['header'])->toContain('Tanggal Efektif');
    expect(array_keys($b['rows']))->toBe([4, 5, 6, 10, 11]); // header ke-2 (9) dan TOTAL (7) hilang

    $i = array_flip($b['header']);
    $r = $b['rows'];
    expect($r[6][$i['NAMA SUPPLIER']])->toBe('ASEP FRAME');           // diisi dari baris 5
    expect($r[6][$i['NO PO']])->toBe('260710/1/CKH');
    expect($r[11][$i['NAMA SUPPLIER']])->toBe('SAEatk');
    expect($r[11][$i['NO PO']])->toBe('260716/1/CWW');
    expect($r[5][$i['Tanggal Efektif']])->toBe('14/07/2026');          // tgl PO
    expect((string) $r[4][$i['Tanggal Efektif']])->toBe('46363');       // serial Excel dibiarkan untuk parser tanggal
    expect($r[10][$i['TGL PO']])->toBe('16/07/2026');
});

test('tebak pemetaan memakai kolom Tanggal Efektif dan kategori', function () {
    $path = berkasBlok();
    $svc = new ImportService(new TanggalParser());
    $b = $svc->baca($path);
    @unlink($path);
    $peta = $svc->tebakPemetaan('riwayat', $b['header']);
    expect($b['header'][$peta['tanggal']])->toBe('Tanggal Efektif');
    expect($b['header'][$peta['supplier']])->toBe('NAMA SUPPLIER');
    expect($b['header'][$peta['kategori']])->toBe('KATEGORI : SUPPLIES / BAHAN BAKU');
    expect($b['header'][$peta['harga']])->toBe('HARGA');
});

test('pembersih nama barang dan satuan', function () {
    expect(MasterBarangImporter::bersihkan('Paper 8" (untuk SMB)'))->toBe('Paper 8"');
    expect(MasterBarangImporter::bersihkan('PIPA AC 1/2 (CANCEL)'))->toBe('PIPA AC 1/2');
    expect(MasterBarangImporter::bersihkan('PAKU JOIN 7MM (xiong ye)'))->toBe('PAKU JOIN 7MM (xiong ye)');
    expect(MasterBarangImporter::bersihkan('Paper 6" =2ROLL'))->toBe('Paper 6"');
    expect(MasterBarangImporter::bakuSatuan('btl'))->toBe('BOTOL');
    expect(MasterBarangImporter::bakuSatuan('JRG'))->toBe('JERIGEN');
    expect(MasterBarangImporter::bakuSatuan('Roll'))->toBe('ROLL');
});
