<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Perusahaan;
use App\Services\Procurement\Import\ImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ImportController extends Controller
{
    public function __construct(private ImportService $import)
    {
    }

    public function index()
    {
        return view('procurement.import.index', ['jenis' => ImportService::JENIS]);
    }

    public function template(string $jenis)
    {
        abort_unless(isset(ImportService::FIELD[$jenis]), 404);
        $wb = new Spreadsheet();
        $ws = $wb->getActiveSheet();
        $contoh = $jenis === 'supplier'
            ? [['PT Perdana Paper', 'Supplier Tetap', 'Budi', '021123456', '08123456789', 'sales@perdana.test', 'Jl. Contoh 1', '', 'NET30']]
            : [['04/05/2026', 'Perdana Paper', 'KRT-A4', 10, 'Rim', 55000, 'PO-001', 'CKU']];
        foreach (array_values(ImportService::FIELD[$jenis]) as $i => [$label]) {
            $ws->setCellValue([$i + 1, 1], $label);
            foreach ($contoh as $r => $baris) {
                $ws->setCellValueExplicit([$i + 1, $r + 2], (string) ($baris[$i] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $ws->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
        }
        $ws->getStyle([1, 1, count(ImportService::FIELD[$jenis]), 1])->getFont()->setBold(true);

        return response()->streamDownload(fn () => (new Xlsx($wb))->save('php://output'), "template-import-{$jenis}.xlsx");
    }

    public function unggah(Request $request)
    {
        $data = $request->validate([
            'jenis' => ['required', 'in:' . implode(',', array_keys(ImportService::JENIS))],
            'berkas' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv,txt'],
        ], ['berkas.mimes' => 'Berkas harus .xlsx, .xls, atau .csv.', 'berkas.max' => 'Ukuran berkas maksimal 5 MB.']);

        $token = bin2hex(random_bytes(16));
        $ext = strtolower($request->file('berkas')->getClientOriginalExtension() ?: 'xlsx');
        Storage::disk('local')->putFileAs("procurement/import/{$token}", $request->file('berkas'), "berkas.{$ext}");
        Storage::disk('local')->put("procurement/import/{$token}/meta.json", json_encode([
            'jenis' => $data['jenis'], 'nama' => $request->file('berkas')->getClientOriginalName(), 'user_id' => $request->user()->id, 'ext' => $ext,
        ]));

        return redirect()->route('procurement.import.preview', $token);
    }

    public function preview(Request $request, string $token)
    {
        [$meta, $path] = $this->muat($request, $token);
        $berkas = $this->bacaAman($path, $request->integer('sheet'));
        if (is_string($berkas)) {
            return redirect()->route('procurement.import.index')->with('error', $berkas);
        }

        $peta = $this->petaDariRequest($request, $meta['jenis'], $berkas['header']);
        $opsi = $this->opsiDariRequest($request);
        $analisis = $this->import->analisis($meta['jenis'], $berkas['rows'], $peta, $opsi);
        $hitung = collect($analisis)->countBy('status');

        return view('procurement.import.preview', [
            'token' => $token, 'meta' => $meta, 'berkas' => $berkas, 'peta' => $peta, 'opsi' => $opsi,
            'sheet' => $request->integer('sheet'),
            'field' => ImportService::FIELD[$meta['jenis']],
            'analisis' => $analisis, 'hitung' => $hitung,
            'perusahaan' => Perusahaan::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'wajibLengkap' => collect(ImportService::FIELD[$meta['jenis']])->every(fn ($f, $k) => !$f[1] || ($peta[$k] ?? null) !== null),
        ]);
    }

    public function proses(Request $request, string $token)
    {
        [$meta, $path] = $this->muat($request, $token);
        $berkas = $this->bacaAman($path, $request->integer('sheet'));
        if (is_string($berkas)) {
            return redirect()->route('procurement.import.index')->with('error', $berkas);
        }
        $peta = $this->petaDariRequest($request, $meta['jenis'], $berkas['header']);
        foreach (ImportService::FIELD[$meta['jenis']] as $k => $f) {
            if ($f[1] && ($peta[$k] ?? null) === null) {
                return back()->with('error', "Kolom wajib \"{$f[0]}\" belum dipetakan.");
            }
        }

        // Selalu analisis ulang dari berkas; hanya nomor baris yang dicentang yang dipercaya dari klien.
        $analisis = $this->import->analisis($meta['jenis'], $berkas['rows'], $peta, $this->opsiDariRequest($request));
        $hasil = $this->import->proses($meta['jenis'], $analisis, (array) $request->input('pilih', []), $request->user(), $meta['nama']);

        Storage::disk('local')->put("procurement/import/{$token}/hasil.json", json_encode($hasil + ['jenis' => $meta['jenis'], 'nama' => $meta['nama']]));
        Storage::disk('local')->delete("procurement/import/{$token}/berkas.{$meta['ext']}");

        return redirect()->route('procurement.import.hasil', $token);
    }

    public function hasil(Request $request, string $token)
    {
        [$meta] = $this->muat($request, $token, false);
        $json = Storage::disk('local')->get("procurement/import/{$token}/hasil.json");
        abort_unless($json, 404);

        return view('procurement.import.hasil', ['hasil' => json_decode($json, true), 'meta' => $meta]);
    }

    /** @return array{0:array,1:string} */
    private function muat(Request $request, string $token, bool $perluBerkas = true): array
    {
        abort_unless(preg_match('/^[a-f0-9]{32}$/', $token), 404);
        $json = Storage::disk('local')->get("procurement/import/{$token}/meta.json");
        abort_unless($json, 404);
        $meta = json_decode($json, true);
        abort_unless((int) $meta['user_id'] === (int) $request->user()->id, 403);
        $path = Storage::disk('local')->path("procurement/import/{$token}/berkas.{$meta['ext']}");
        if ($perluBerkas && !is_file($path)) {
            abort(410, 'Berkas impor sudah diproses atau kedaluwarsa.');
        }

        return [$meta, $path];
    }

    /** @return array|string berkas terbaca, atau pesan galat */
    private function bacaAman(string $path, int $sheet): array|string
    {
        try {
            $berkas = $this->import->baca($path, $sheet);
        } catch (\Throwable $e) {
            report($e);

            return 'Berkas tidak dapat dibaca. Pastikan formatnya .xlsx/.xls/.csv yang valid.';
        }

        return empty($berkas['header']) ? 'Berkas kosong.' : $berkas;
    }

    private function petaDariRequest(Request $request, string $jenis, array $header): array
    {
        $tebak = $this->import->tebakPemetaan($jenis, $header);
        if (!$request->has('peta')) {
            return $tebak;
        }
        $peta = [];
        foreach (array_keys(ImportService::FIELD[$jenis]) as $f) {
            $v = $request->input("peta.{$f}");
            $peta[$f] = ($v === null || $v === '' || !ctype_digit((string) $v) || (int) $v >= count($header)) ? null : (int) $v;
        }

        return $peta;
    }

    private function opsiDariRequest(Request $request): array
    {
        return [
            'tahun' => max(2000, min(2100, (int) ($request->input('tahun') ?: now()->year))),
            'perusahaan_id' => $request->integer('perusahaan_id') ?: null,
            // Pertama kali dibuka (belum ada pemetaan terkirim) membuat barang baru aktif secara default.
            'buat_barang' => $request->has('peta') || $request->has('buat_barang') ? $request->boolean('buat_barang') : true,
            'min_frekuensi' => max(1, min(50, (int) ($request->input('min_frekuensi') ?: 2))),
        ];
    }
}
