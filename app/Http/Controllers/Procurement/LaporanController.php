<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Cabang;
use App\Models\Pemasok;
use App\Models\Perusahaan;
use App\Services\Procurement\LaporanService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class LaporanController extends Controller
{
    private const AKUNTANSI = [
        'akuntansi-po' => ['Ekspor Akuntansi — PO', 'Satu baris per baris PO terbit. Format generik; pemetaan ke software akuntansi menyusul.'],
        'akuntansi-gr' => ['Ekspor Akuntansi — Penerimaan Barang (GR)', 'Satu baris per baris GR yang diposting, bernilai harga PO.'],
    ];

    public function __construct(private LaporanService $laporan)
    {
    }

    public function index()
    {
        return view('procurement.laporan.index', ['daftar' => LaporanService::DAFTAR, 'akuntansi' => self::AKUNTANSI]);
    }

    public function show(Request $request, string $kode)
    {
        $this->pastikanKode($kode);
        $f = $this->filter($request, $kode);
        $hasil = $this->laporan->jalankan($kode, $f);
        $perlu = $this->perluFilter($kode);

        return view('procurement.laporan.show', [
            'kode' => $kode,
            'meta' => LaporanService::DAFTAR[$kode] ?? self::AKUNTANSI[$kode],
            'hasil' => $hasil,
            'f' => $f,
            'perlu' => $perlu,
            'perusahaan' => Perusahaan::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'cabang' => $this->accessibleCabangQuery()->get(['id', 'nama']),
            'pemasok' => $perlu['pemasok'] ? Pemasok::query()->where('status', true)->orderBy('nama')->get(['id', 'nama']) : collect(),
            'dimensi' => LaporanService::DIMENSI,
            'batas' => 500,
        ]);
    }

    public function export(Request $request, string $kode, string $format)
    {
        $this->pastikanKode($kode);
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);
        $hasil = $this->laporan->jalankan($kode, $this->filter($request, $kode));

        $sheet = new Spreadsheet();
        $ws = $sheet->getActiveSheet()->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '-', $hasil['judul']), 0, 31));
        foreach ($hasil['kolom'] as $i => [$nama]) {
            $ws->setCellValue([$i + 1, 1], $nama);
        }
        $n = count($hasil['kolom']);
        $ws->getStyle([1, 1, $n, 1])->getFont()->setBold(true);
        $ws->getStyle([1, 1, $n, 1])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');
        $ws->freezePane('A2');

        foreach ($hasil['baris'] as $r => $baris) {
            foreach ($baris as $c => $nilai) {
                $tipe = $hasil['kolom'][$c][1] ?? 'teks';
                // Sel teks selalu disimpan sebagai string (cegah injeksi formula / kode berawalan nol hilang).
                if (is_string($nilai) || $nilai === null) {
                    $ws->setCellValueExplicit([$c + 1, $r + 2], (string) $nilai, DataType::TYPE_STRING);
                } else {
                    $ws->setCellValue([$c + 1, $r + 2], $nilai);
                    if ($tipe === 'rp') {
                        $ws->getStyle([$c + 1, $r + 2])->getNumberFormat()->setFormatCode('#,##0');
                    }
                }
            }
        }
        for ($c = 1; $c <= $n; $c++) {
            $ws->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        $nama = 'procurement-' . $kode . '-' . now()->format('Ymd-His') . '.' . $format;
        $tulis = $format === 'csv' ? (new Csv($sheet))->setUseBOM(true) : new Xlsx($sheet);

        return response()->streamDownload(fn () => $tulis->save('php://output'), $nama, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function pastikanKode(string $kode): void
    {
        abort_unless(isset(LaporanService::DAFTAR[$kode]) || isset(self::AKUNTANSI[$kode]), 404);
    }

    private function perluFilter(string $kode): array
    {
        return [
            'tanggal' => !in_array($kode, ['pr-outstanding', 'po-outstanding', 'budget'], true),
            'periode' => $kode === 'budget',
            'dimensi' => $kode === 'pengeluaran',
            'barang' => $kode === 'harga',
            'pemasok' => $kode === 'harga',
        ];
    }

    private function filter(Request $request, string $kode): array
    {
        $in = $request->validate([
            'dari' => ['nullable', 'date'], 'sampai' => ['nullable', 'date'],
            'perusahaan_id' => ['nullable', 'integer'], 'cabang_id' => ['nullable', 'integer'],
            'dimensi' => ['nullable', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:100'],
            'pemasok_id' => ['nullable', 'integer'], 'periode' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
        ]);

        $perlu = $this->perluFilter($kode);
        if ($perlu['tanggal'] && empty($in['dari']) && !$request->has('dari')) {
            $in['dari'] = now()->startOfMonth()->toDateString();
            $in['sampai'] = $in['sampai'] ?? today()->toDateString();
        }

        // Batas akses cabang user selalu diterapkan; filter cabang hanya menyempit di dalamnya.
        $diizinkan = $this->hasCabangRestriction() ? $this->accessibleCabangIds() : null;
        if (!empty($in['cabang_id']) && $diizinkan !== null && !in_array((int) $in['cabang_id'], $diizinkan, true)) {
            $in['cabang_id'] = null;
        }
        $in['cabang_ids'] = $diizinkan;

        return $in;
    }
}
