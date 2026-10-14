<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
use App\Models\PesananPenjualan;
use App\Services\MemberPhone;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'blocked'])],
            'sort' => ['nullable', Rule::in(['nama', 'member_code', 'phone_number', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $cabangId = $this->activeCabangId();
        $query = Pelanggan::query()->where('is_member', true)->where('cabang_id', $cabangId);
        if (!empty($validated['q'])) {
            $term = trim($validated['q']);
            $normalized = null;
            try { $normalized = MemberPhone::normalize($term); } catch (InvalidArgumentException) {}
            $query->where(function ($builder) use ($term, $normalized) {
                $builder->where('nama', 'like', "%{$term}%")
                    ->orWhere('member_id', $term)
                    ->orWhere('member_code', 'like', "%{$term}%")
                    ->orWhere('referral_code', 'like', "%{$term}%")
                    ->orWhere('no_hp', 'like', "%{$term}%");
                if ($normalized) $builder->orWhere('phone_number', $normalized);
            });
        }
        if (!empty($validated['status'])) $query->where('membership_status', $validated['status']);
        $sort = $validated['sort'] ?? 'created_at';
        $members = $query->orderBy($sort, $validated['direction'] ?? 'desc')->paginate(20)->withQueryString();

        return view('pages.member.index', [
            'members' => $members,
            'cabangId' => $cabangId,
            'cabangAktif' => $cabangId ? \App\Models\Cabang::query()->find($cabangId) : null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateMember($request);
        $cabangId = $this->activeCabangId();
        abort_if(!$cabangId, 422, 'Pilih cabang aktif sebelum mendaftarkan member.');
        try {
            DB::transaction(function () use ($validated, $cabangId) {
                $phone = MemberPhone::normalize($validated['phone_number']);
                $member = Pelanggan::query()->create([
                    'member_id' => (string) Str::uuid(),
                    'member_code' => 'MBR-' . $phone,
                    'cabang_id' => $cabangId,
                    'is_member' => true,
                    'nama' => trim($validated['nama']),
                    'no_hp' => $phone,
                    'phone_number' => $phone,
                    'phone_verified' => false,
                    'email' => $validated['email'] ?? null,
                    'alamat' => $validated['alamat'] ?? null,
                    'date_of_birth' => $validated['date_of_birth'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                    'membership_status' => 'active',
                    'referral_code' => $this->normalizeReferralCode($validated['referral_code'] ?? null),
                ]);
                if (!$member->referral_code) {
                    $member->update(['referral_code' => 'REF-' . str_pad((string) $member->id, 8, '0', STR_PAD_LEFT)]);
                }
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) return back()->withInput()->withErrors(['phone_number' => 'Nomor HP sudah terdaftar sebagai member.']);
            throw $exception;
        }

        return redirect()->route('members.index')->with('success', 'Member berhasil didaftarkan.');
    }

    public function update(Request $request, Pelanggan $member)
    {
        abort_unless($member->is_member, 404);
        abort_unless((int) $member->cabang_id === (int) $this->activeCabangId(), 404);
        $validated = $this->validateMember($request, $member);
        try {
            DB::transaction(function () use ($validated, $member) {
                $phone = MemberPhone::normalize($validated['phone_number']);
                $member->update([
                    'nama' => trim($validated['nama']), 'no_hp' => $phone, 'phone_number' => $phone,
                    'email' => $validated['email'] ?? null, 'alamat' => $validated['alamat'] ?? null,
                    'date_of_birth' => $validated['date_of_birth'] ?? null, 'gender' => $validated['gender'] ?? null,
                    'phone_verified' => $phone === $member->phone_number ? $member->phone_verified : false,
                    'referral_code' => $this->normalizeReferralCode($validated['referral_code'] ?? null) ?: $member->referral_code,
                ]);
            });
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) return back()->withInput()->withErrors(['phone_number' => 'Nomor HP sudah digunakan member lain.']);
            throw $exception;
        }

        return redirect()->route('members.index')->with('success', 'Data member berhasil diperbarui.');
    }

    public function status(Request $request, Pelanggan $member)
    {
        abort_unless($member->is_member, 404);
        abort_unless((int) $member->cabang_id === (int) $this->activeCabangId(), 404);
        $validated = $request->validate(['membership_status' => ['required', Rule::in(['active', 'inactive', 'blocked'])]]);
        $member->update(['membership_status' => $validated['membership_status']]);
        return redirect()->route('members.index')->with('success', 'Status member berhasil diperbarui.');
    }

    public function referralReport(Request $request)
    {
        $validated = $request->validate([
            'referral_code' => ['nullable', 'string', 'max:20'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'cabang_id' => ['nullable', 'exists:cabang,id'],
        ]);

        $cabangAktif = $this->activeCabangId();
        abort_if(!$cabangAktif, 422, 'Pilih cabang aktif untuk melihat rekap referral.');
        $query = PesananPenjualan::query()
            ->from('pesanan_penjualan as pz')
            ->leftJoin('pelanggan as member', 'member.id', '=', 'pz.referral_member_id')
            ->where('member.cabang_id', $cabangAktif)
            ->where('pz.cabang_id', $cabangAktif)
            ->whereNotNull('pz.referral_code')
            ->where('pz.referral_code', '<>', '')
            ->selectRaw("pz.referral_member_id, pz.referral_code, COALESCE(member.nama, 'Member dihapus') as nama_member, COUNT(pz.id) as transaksi_count, COALESCE(SUM(pz.total), 0) as total_transaksi, COALESCE(SUM(pz.paid_total), 0) as total_dibayar, MIN(pz.created_at) as pertama_dipakai, MAX(pz.created_at) as terakhir_dipakai")
            ->groupBy('pz.referral_member_id', 'pz.referral_code', 'member.nama');

        $this->applyCabangScope($query, 'pz.cabang_id');
        if (!empty($validated['cabang_id']) && (int) $validated['cabang_id'] !== (int) $cabangAktif) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cabang_id' => ['Member referral harus direkap dari cabang tempat member terdaftar.']]);
        }
        if (!empty($validated['referral_code'])) $query->where('pz.referral_code', 'like', '%' . strtoupper(trim($validated['referral_code'])) . '%');
        if (!empty($validated['date_from'])) $query->whereDate('pz.created_at', '>=', $validated['date_from']);
        if (!empty($validated['date_to'])) $query->whereDate('pz.created_at', '<=', $validated['date_to']);

        $rows = $query->orderByDesc('transaksi_count')->orderBy('pz.referral_code')->paginate(25)->withQueryString();

        return view('pages.member.referral-report', [
            'rows' => $rows,
            'filters' => $validated,
            'cabangAktif' => \App\Models\Cabang::query()->find($cabangAktif),
        ]);
    }

    private function validateMember(Request $request, ?Pelanggan $member = null): array
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'phone_number' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:5000'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'referral_code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/i', Rule::unique('pelanggan', 'referral_code')->ignore($member?->id)],
        ]);
        $validated['referral_code'] = $this->normalizeReferralCode($validated['referral_code'] ?? null);
        try { MemberPhone::normalize($validated['phone_number']); }
        catch (InvalidArgumentException $exception) { throw \Illuminate\Validation\ValidationException::withMessages(['phone_number' => $exception->getMessage()]); }
        $normalized = MemberPhone::normalize($validated['phone_number']);
        $exists = Pelanggan::query()->where('phone_number', $normalized)->when($member, fn ($q) => $q->where('id', '<>', $member->id))->exists();
        if ($exists) throw \Illuminate\Validation\ValidationException::withMessages(['phone_number' => 'Nomor HP sudah digunakan member lain.']);
        return $validated;
    }

    private function normalizeReferralCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));
        return $code === '' ? null : $code;
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? $exception->getCode()), ['23000', '23505'], true);
    }
}
