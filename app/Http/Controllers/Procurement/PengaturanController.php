<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AturanApproval;
use App\Models\AuditLog;
use App\Models\Departemen;
use App\Models\KategoriBudget;
use App\Models\Perusahaan;
use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PengaturanController extends Controller
{
    public function index()
    {
        return view('procurement.pengaturan.index', [
            'departemen' => Departemen::query()->orderBy('nama')->get(),
            'kategori' => KategoriBudget::query()->orderBy('nama')->get(),
            'aturan' => AturanApproval::query()->with(['role', 'user', 'perusahaan', 'kategoriBudget'])->orderBy('level')->orderBy('min_nominal')->get(),
            'roles' => Role::query()->where('status', true)->orderBy('nama')->get(),
            'users' => User::query()->where('status', true)->orderBy('name')->get(['id', 'name']),
            'perusahaan' => Perusahaan::query()->orderBy('nama')->get(['id', 'kode', 'kode_po', 'nama']),
        ]);
    }

    public function ubahKodePo(Request $request, Perusahaan $perusahaan)
    {
        $request->merge(['kode_po' => strtoupper(trim((string) $request->input('kode_po')))]);
        $data = $request->validate([
            'kode_po' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/', Rule::unique('perusahaan', 'kode_po')->ignore($perusahaan->id)],
        ], [
            'kode_po.regex' => 'Kode PO hanya boleh huruf dan angka tanpa spasi.',
            'kode_po.unique' => 'Kode PO sudah dipakai badan usaha lain.',
        ]);
        $sebelum = ['kode_po' => $perusahaan->kode_po];
        $perusahaan->update(['kode_po' => $data['kode_po'] ?: null]);
        AuditLog::catat($perusahaan, 'ubah_kode_po', $sebelum, ['kode_po' => $perusahaan->kode_po], null, $request->user());

        return back()->with('success', 'Kode PO ' . $perusahaan->nama . ' diperbarui. Berlaku untuk nomor PO berikutnya.');
    }

    public function simpanDepartemen(Request $request)
    {
        $data = $request->validate(['nama' => ['required', 'string', 'max:100', 'unique:departemen,nama']]);
        Departemen::query()->create($data + ['status' => true]);

        return back()->with('success', 'Departemen ditambahkan.');
    }

    public function ubahDepartemen(Request $request, Departemen $departemen)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('departemen', 'nama')->ignore($departemen->id)],
            'status' => ['nullable', 'boolean'],
        ]);
        $departemen->update(['nama' => $data['nama'], 'status' => (bool) ($data['status'] ?? false)]);

        return back()->with('success', 'Departemen diperbarui.');
    }

    public function hapusDepartemen(Departemen $departemen)
    {
        if (PermintaanBarang::query()->where('departemen_id', $departemen->id)->exists()) {
            return back()->with('error', 'Departemen sudah dipakai PR. Nonaktifkan saja.');
        }
        $departemen->delete();

        return back()->with('success', 'Departemen dihapus.');
    }

    public function simpanKategori(Request $request)
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:kategori_budget,kode'],
            'nama' => ['required', 'string', 'max:100'],
        ]);
        KategoriBudget::query()->create($data + ['status' => true]);

        return back()->with('success', 'Kategori budget ditambahkan.');
    }

    public function ubahKategori(Request $request, KategoriBudget $kategoriBudget)
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', Rule::unique('kategori_budget', 'kode')->ignore($kategoriBudget->id)],
            'nama' => ['required', 'string', 'max:100'],
            'status' => ['nullable', 'boolean'],
        ]);
        $kategoriBudget->update($data + ['status' => (bool) ($data['status'] ?? false)]);

        return back()->with('success', 'Kategori budget diperbarui.');
    }

    public function hapusKategori(KategoriBudget $kategoriBudget)
    {
        if (PermintaanBarang::query()->where('kategori_budget_id', $kategoriBudget->id)->exists()) {
            return back()->with('error', 'Kategori sudah dipakai PR. Nonaktifkan saja.');
        }
        $kategoriBudget->delete();

        return back()->with('success', 'Kategori budget dihapus.');
    }

    public function simpanAturan(Request $request)
    {
        $aturan = AturanApproval::query()->create($this->validasiAturan($request));
        AuditLog::catat($aturan, 'buat_aturan', null, $aturan->toArray());

        return back()->with('success', 'Aturan approval ditambahkan.');
    }

    public function ubahAturan(Request $request, AturanApproval $aturanApproval)
    {
        $lama = $aturanApproval->toArray();
        $aturanApproval->update($this->validasiAturan($request));
        AuditLog::catat($aturanApproval, 'ubah_aturan', $lama, $aturanApproval->fresh()->toArray());

        return back()->with('success', 'Aturan approval diperbarui.');
    }

    public function hapusAturan(AturanApproval $aturanApproval)
    {
        AuditLog::catat($aturanApproval, 'hapus_aturan', $aturanApproval->toArray(), null);
        $aturanApproval->delete();

        return back()->with('success', 'Aturan approval dihapus.');
    }

    private function validasiAturan(Request $request): array
    {
        $data = $request->validate([
            'level' => ['required', 'integer', 'between:1,9'],
            'min_nominal' => ['required', 'numeric', 'min:0'],
            'max_nominal' => ['nullable', 'numeric', 'gt:min_nominal'],
            'role_id' => ['nullable', 'exists:roles,id'],
            'user_id' => ['nullable', 'exists:users,id'],
            'perusahaan_id' => ['nullable', 'exists:perusahaan,id'],
            'kategori_budget_id' => ['nullable', 'exists:kategori_budget,id'],
            'status' => ['nullable', 'boolean'],
        ]);

        if (empty($data['role_id']) && empty($data['user_id'])) {
            throw ValidationException::withMessages(['role_id' => ['Pilih role atau user approver.']]);
        }

        $data['status'] = (bool) ($data['status'] ?? false);
        $data['max_nominal'] = ($data['max_nominal'] ?? '') === '' ? null : $data['max_nominal'];

        return $data;
    }
}
