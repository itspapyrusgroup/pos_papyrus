<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Cabang;
use App\Models\KategoriBudget;
use App\Models\Perusahaan;
use App\Services\Procurement\BudgetService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BudgetController extends Controller
{
    public function __construct(private BudgetService $budget)
    {
    }

    public function index(Request $request)
    {
        $periode = $this->periode($request);
        $perusahaanId = $request->integer('perusahaan_id') ?: null;

        $cabangIds = $this->hasCabangRestriction() ? $this->accessibleCabangIds() : null;
        $baris = Budget::query()->with(['perusahaan', 'kategori', 'cabang'])->where('periode', $periode)
            ->when($perusahaanId, fn ($q) => $q->where('perusahaan_id', $perusahaanId))
            ->when($cabangIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('cabang_id')->orWhereIn('cabang_id', $cabangIds)))
            ->orderBy('perusahaan_id')->orderBy('kategori_budget_id')->get();

        return view('procurement.budget.index', [
            'periode' => $periode,
            'perusahaanId' => $perusahaanId,
            'baris' => $baris,
            'ringkasan' => $this->budget->ringkasan($periode, $perusahaanId, $cabangIds),
            'perusahaan' => Perusahaan::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'kategori' => KategoriBudget::query()->where('status', true)->orderBy('nama')->get(['id', 'nama']),
            'cabang' => Cabang::query()->where('status', true)->orderBy('nama')->get(['id', 'nama']),
            'mode' => $this->budget->mode(),
            'bolehKelola' => $request->user()->hasPermission('procurement.budget.manage'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);
        $this->ensureCabangAccessible($data['cabang_id'] ? (int) $data['cabang_id'] : null);
        $ada = Budget::query()->where(array_diff_key($data, ['nominal' => 1, 'catatan' => 1]))->when(!$data['cabang_id'], fn ($q) => $q->whereNull('cabang_id'))->first();
        if ($ada) {
            throw ValidationException::withMessages(['nominal' => 'Pagu untuk kombinasi ini sudah ada. Ubah barisnya saja.']);
        }
        $b = Budget::query()->create($data + ['dibuat_oleh' => $request->user()->id]);
        AuditLog::catat($b, 'buat', null, $b->only(['periode', 'perusahaan_id', 'kategori_budget_id', 'cabang_id', 'nominal']), null, $request->user());

        return redirect()->route('procurement.budget.index', ['periode' => $data['periode']])->with('success', 'Pagu ditambahkan.');
    }

    public function update(Request $request, Budget $budget)
    {
        $this->ensureCabangAccessible($budget->cabang_id ? (int) $budget->cabang_id : null);
        $data = $request->validate(['nominal' => ['required', 'numeric', 'min:0', 'max:99999999999999'], 'catatan' => ['nullable', 'string', 'max:255']]);
        $sebelum = $budget->only(['nominal', 'catatan']);
        $budget->update($data);
        AuditLog::catat($budget, 'ubah', $sebelum, $budget->only(['nominal', 'catatan']), null, $request->user());

        return back()->with('success', 'Pagu diperbarui.');
    }

    public function destroy(Request $request, Budget $budget)
    {
        $this->ensureCabangAccessible($budget->cabang_id ? (int) $budget->cabang_id : null);
        AuditLog::catat($budget, 'hapus', $budget->only(['periode', 'perusahaan_id', 'kategori_budget_id', 'nominal']), null, null, $request->user());
        $budget->delete();

        return back()->with('success', 'Pagu dihapus.');
    }

    /** Salin seluruh pagu dari periode lain (baris yang sudah ada di periode tujuan dilewati). */
    public function salin(Request $request)
    {
        $data = $request->validate(['dari' => ['required', 'date_format:Y-m'], 'ke' => ['required', 'date_format:Y-m', 'different:dari']]);
        $cabangIds = $this->hasCabangRestriction() ? $this->accessibleCabangIds() : null;
        $jumlah = 0;
        foreach (Budget::query()->where('periode', $data['dari'])
            ->when($cabangIds !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('cabang_id')->orWhereIn('cabang_id', $cabangIds)))
            ->get() as $b) {
            $sudah = Budget::query()->where(['periode' => $data['ke'], 'perusahaan_id' => $b->perusahaan_id, 'kategori_budget_id' => $b->kategori_budget_id])
                ->when($b->cabang_id, fn ($q) => $q->where('cabang_id', $b->cabang_id), fn ($q) => $q->whereNull('cabang_id'))->exists();
            if (!$sudah) {
                Budget::query()->create(['periode' => $data['ke']] + $b->only(['perusahaan_id', 'kategori_budget_id', 'cabang_id', 'nominal', 'catatan']) + ['dibuat_oleh' => $request->user()->id]);
                $jumlah++;
            }
        }

        return redirect()->route('procurement.budget.index', ['periode' => $data['ke']])->with('success', "{$jumlah} pagu disalin dari {$data['dari']}.");
    }

    private function validasi(Request $request): array
    {
        $data = $request->validate([
            'periode' => ['required', 'date_format:Y-m'],
            'perusahaan_id' => ['required', 'exists:perusahaan,id'],
            'kategori_budget_id' => ['required', 'exists:kategori_budget,id'],
            'cabang_id' => ['nullable', 'exists:cabang,id'],
            'nominal' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);
        $data['cabang_id'] = $data['cabang_id'] ?? null;
        $data['catatan'] = $data['catatan'] ?? null;

        return $data;
    }

    private function periode(Request $request): string
    {
        $p = (string) $request->input('periode');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) ? $p : BudgetService::periode();
    }
}
