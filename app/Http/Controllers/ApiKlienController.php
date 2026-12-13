<?php

namespace App\Http\Controllers;

use App\Models\ApiKlien;
use App\Models\AuditLog;
use App\Models\Cabang;
use Illuminate\Http\Request;

/** Kelola token API baca-saja untuk aplikasi eksternal (lihat docs/PROCUREMENT.md → API /api/v1). */
class ApiKlienController extends Controller
{
    public function index()
    {
        return view('pages.master.konfigurasi.api_klien.index', [
            'klien' => ApiKlien::query()->orderByDesc('id')->get(),
            'cabangList' => Cabang::query()->orderBy('nama')->get(['id', 'kode', 'nama']),
            'baseUrl' => url('/api/v1'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validasi($request);
        [$klien, $token] = ApiKlien::buat($data['nama'], $data['cabang_ids'] ?? null, $data['kedaluwarsa_pada'] ?? null);
        AuditLog::catat($klien, 'buat_api_klien', null, ['nama' => $klien->nama, 'cabang_ids' => $klien->cabang_ids], null, $request->user());

        return redirect()->route('konfigurasi.api-klien')
            ->with('success', "Token untuk '{$klien->nama}' dibuat.")
            ->with('token_baru', ['nama' => $klien->nama, 'token' => $token]);
    }

    public function update(Request $request, ApiKlien $apiKlien)
    {
        $data = $this->validasi($request);
        $sebelum = $apiKlien->only(['nama', 'cabang_ids', 'aktif', 'kedaluwarsa_pada']);
        $apiKlien->update([
            'nama' => $data['nama'],
            'cabang_ids' => $data['cabang_ids'] ?? null,
            'kedaluwarsa_pada' => $data['kedaluwarsa_pada'] ?? null,
            'aktif' => $request->boolean('aktif'),
        ]);
        AuditLog::catat($apiKlien, 'ubah_api_klien', $sebelum, $apiKlien->only(['nama', 'cabang_ids', 'aktif', 'kedaluwarsa_pada']), null, $request->user());

        return back()->with('success', 'Aplikasi diperbarui.');
    }

    /** Ganti token (token lama langsung tidak berlaku). */
    public function tokenBaru(Request $request, ApiKlien $apiKlien)
    {
        $token = 'pp_' . \Illuminate\Support\Str::random(48);
        $apiKlien->update(['token_hash' => ApiKlien::hash($token)]);
        AuditLog::catat($apiKlien, 'token_baru_api_klien', null, ['nama' => $apiKlien->nama], null, $request->user());

        return back()->with('success', "Token '{$apiKlien->nama}' diganti. Token lama tidak berlaku lagi.")
            ->with('token_baru', ['nama' => $apiKlien->nama, 'token' => $token]);
    }

    public function destroy(Request $request, ApiKlien $apiKlien)
    {
        AuditLog::catat($apiKlien, 'hapus_api_klien', ['nama' => $apiKlien->nama], null, null, $request->user());
        $apiKlien->delete();

        return back()->with('success', 'Aplikasi dihapus dan tokennya tidak berlaku lagi.');
    }

    private function validasi(Request $request): array
    {
        return $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'cabang_ids' => ['nullable', 'array'],
            'cabang_ids.*' => ['integer', 'exists:cabang,id'],
            'kedaluwarsa_pada' => ['nullable', 'date', 'after:today'],
        ], ['kedaluwarsa_pada.after' => 'Tanggal kedaluwarsa harus setelah hari ini.']);
    }
}
