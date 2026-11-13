<?php

namespace App\Http\Controllers;

use App\Models\Pelanggan;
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
        $selectedCreateCabangIds = array_map('intval', (array) old('cabang_ids', $cabangId ? [$cabangId] : []));
        $accessibleCabangIds = $this->accessibleCabangIds();
        $query = Pelanggan::query()->with(['cabangs:id,nama,kode', 'cabang:id,nama,kode'])->where('is_member', true)
            ->where(function ($builder) use ($cabangId) {
                $builder->whereHas('cabangs', fn ($branchQuery) => $branchQuery->where('cabang.id', $cabangId))
                    ->orWhere('cabang_id', $cabangId);
            });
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
            'createCabangs' => $selectedCreateCabangIds
                ? $this->accessibleCabangQuery()->whereIn('id', $selectedCreateCabangIds)->get(['id', 'nama'])
                : collect(),
            'accessibleCabangIds' => $accessibleCabangIds,
        ]);
    }

    public function searchCabangOptions(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $cabangs = $this->accessibleCabangQuery()
            ->when($term !== '', fn ($query) => $query->where(function ($branchQuery) use ($term) {
                $branchQuery->where('nama', 'like', '%' . $term . '%')
                    ->orWhere('kode', 'like', '%' . $term . '%');
            }))
            ->limit(20)
            ->get(['id', 'nama', 'kode']);

        return response()->json(['results' => $cabangs->map(fn ($cabang) => [
            'id' => $cabang->id,
            'text' => trim($cabang->kode . ' - ' . $cabang->nama, ' -'),
        ])->values()]);
    }

    public function searchReferralCodes(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $memberId = $request->integer('member_id') ?: null;
        if ($memberId) {
            $member = Pelanggan::query()->where('is_member', true)->whereKey($memberId)->firstOrFail();
            abort_unless($this->memberBelongsToBranch($member, (int) $this->activeCabangId()), 404);
        }

        $codes = DB::table('member_referral_codes')
            ->when($term !== '', fn ($query) => $query->where('code', 'like', '%' . $term . '%'))
            ->orderBy('code')
            ->limit(20)
            ->get(['code']);

        return response()->json(['results' => $codes->map(fn ($row) => ['id' => $row->code, 'text' => $row->code])->values()]);
    }

    public function referralSettings()
    {
        $codes = DB::table('member_referral_codes as codes')
            ->select('codes.id', 'codes.code', 'codes.created_at')
            ->selectSub(DB::table('pelanggan as members')->selectRaw('COUNT(*)')->whereColumn('members.referral_code', 'codes.code')->where('members.is_member', true), 'claim_count')
            ->orderByDesc('codes.id')
            ->paginate(30);
        $availableCount = DB::table('member_referral_codes')->count();

        return view('pages.member.referral-settings', compact('codes', 'availableCount'));
    }

    public function pointSettings()
    {
        $rupiahPerPoint = (int) (DB::table('member_point_settings')->where('id', 1)->value('rupiah_per_point') ?? 10000);

        return view('pages.member.point-settings', compact('rupiahPerPoint'));
    }

    public function updatePointSettings(Request $request)
    {
        $validated = $request->validate([
            'rupiah_per_point' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ], [
            'rupiah_per_point.required' => 'Nilai rupiah per poin wajib diisi.',
            'rupiah_per_point.integer' => 'Nilai rupiah per poin harus berupa bilangan bulat.',
            'rupiah_per_point.min' => 'Nilai rupiah per poin minimal Rp1.',
            'rupiah_per_point.max' => 'Nilai rupiah per poin maksimal Rp1.000.000.000.',
        ]);

        DB::table('member_point_settings')->updateOrInsert(
            ['id' => 1],
            ['rupiah_per_point' => $validated['rupiah_per_point'], 'updated_at' => now()]
        );

        return redirect()->route('konfigurasi.member-points')->with('success', 'Konfigurasi poin member berhasil disimpan.');
    }

    public function storeCustomReferralCode(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/i', 'unique:member_referral_codes,code'],
        ]);
        $code = $this->normalizeReferralCode($validated['code']);

        DB::table('member_referral_codes')->insert([
            'code' => $code,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('konfigurasi.member-referral')->with('success', 'Kode referral kustom berhasil ditambahkan ke daftar klaim.');
    }

    public function store(Request $request)
    {
        $validated = $this->validateMember($request);
        $cabangId = $this->activeCabangId();
        abort_if(!$cabangId, 422, 'Pilih cabang aktif sebelum mendaftarkan member.');
        try {
            DB::transaction(function () use ($validated, $cabangId) {
                $phone = MemberPhone::normalize($validated['phone_number']);
                $referralCode = $this->claimReferralCode($validated['referral_code'] ?? null);
                $member = Pelanggan::query()->create([
                    'member_id' => (string) Str::uuid(),
                    'member_code' => 'MBR-' . $phone,
                    'cabang_id' => in_array($cabangId, $validated['cabang_ids'], true) ? $cabangId : $validated['cabang_ids'][0],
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
                    'referral_code' => null,
                ]);
                if ($referralCode) {
                    $member->update(['referral_code' => $referralCode]);
                }
                $member->cabangs()->sync($validated['cabang_ids']);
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
        abort_unless($this->memberBelongsToBranch($member, (int) $this->activeCabangId()), 404);
        $validated = $this->validateMember($request, $member);
        $accessibleCabangIds = $this->accessibleCabangIds();
        $assignedOutsideScope = empty($accessibleCabangIds)
            ? []
            : $member->cabangs()->whereNotIn('cabang.id', $accessibleCabangIds)->pluck('cabang.id')->map(fn ($id) => (int) $id)->all();
        try {
            DB::transaction(function () use ($validated, $member, $assignedOutsideScope) {
                $phone = MemberPhone::normalize($validated['phone_number']);
                $referralCode = $this->claimReferralCode($validated['referral_code'] ?? null);
                $member->update([
                    'cabang_id' => in_array((int) $member->cabang_id, $validated['cabang_ids'], true) ? (int) $member->cabang_id : $validated['cabang_ids'][0],
                    'nama' => trim($validated['nama']), 'no_hp' => $phone, 'phone_number' => $phone,
                    'email' => $validated['email'] ?? null, 'alamat' => $validated['alamat'] ?? null,
                    'date_of_birth' => $validated['date_of_birth'] ?? null, 'gender' => $validated['gender'] ?? null,
                    'phone_verified' => $phone === $member->phone_number ? $member->phone_verified : false,
                    'referral_code' => $referralCode,
                ]);
                $member->cabangs()->sync(array_values(array_unique(array_merge($validated['cabang_ids'], $assignedOutsideScope))));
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
        abort_unless($this->memberBelongsToBranch($member, (int) $this->activeCabangId()), 404);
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
        $query = Pelanggan::query()
            ->where('is_member', true)
            ->whereHas('cabangs', fn ($branchQuery) => $branchQuery->where('cabang.id', $cabangAktif))
            ->whereNotNull('referral_code')
            ->where('referral_code', '<>', '')
            ->selectRaw('referral_code, COUNT(id) as member_count, MIN(created_at) as pendaftaran_pertama, MAX(created_at) as pendaftaran_terakhir')
            ->groupBy('referral_code');

        if (!empty($validated['cabang_id']) && (int) $validated['cabang_id'] !== (int) $cabangAktif) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cabang_id' => ['Member referral harus direkap dari cabang tempat member terdaftar.']]);
        }
        if (!empty($validated['referral_code'])) $query->where('referral_code', 'like', '%' . strtoupper(trim($validated['referral_code'])) . '%');
        if (!empty($validated['date_from'])) $query->whereDate('created_at', '>=', $validated['date_from']);
        if (!empty($validated['date_to'])) $query->whereDate('created_at', '<=', $validated['date_to']);

        $usedCodesQuery = Pelanggan::query()
            ->where('is_member', true)
            ->whereHas('cabangs', fn ($branchQuery) => $branchQuery->where('cabang.id', $cabangAktif))
            ->whereNotNull('referral_code')
            ->where('referral_code', '<>', '');
        if (!empty($validated['referral_code'])) $usedCodesQuery->where('referral_code', 'like', '%' . strtoupper(trim($validated['referral_code'])) . '%');
        if (!empty($validated['date_from'])) $usedCodesQuery->whereDate('created_at', '>=', $validated['date_from']);
        if (!empty($validated['date_to'])) $usedCodesQuery->whereDate('created_at', '<=', $validated['date_to']);

        $rows = $query->orderByDesc('member_count')->orderBy('referral_code')->paginate(25)->withQueryString();
        $referralCodeCount = DB::table('member_referral_codes')->count();
        $usedReferralCodeCount = (clone $usedCodesQuery)->distinct()->count('referral_code');

        return view('pages.member.referral-report', [
            'rows' => $rows,
            'filters' => $validated,
            'cabangAktif' => \App\Models\Cabang::query()->find($cabangAktif),
            'referralCodeCount' => $referralCodeCount,
            'usedReferralCodeCount' => $usedReferralCodeCount,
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
            'referral_code' => ['nullable', 'string', 'max:20'],
            'cabang_ids' => ['required', 'array', 'min:1'],
            'cabang_ids.*' => ['required', 'integer', 'distinct', 'exists:cabang,id'],
        ]);
        $validated['cabang_ids'] = array_map('intval', $validated['cabang_ids']);
        foreach ($validated['cabang_ids'] as $cabangId) $this->ensureCabangAccessible($cabangId);
        $validated['referral_code'] = $this->normalizeReferralCode($validated['referral_code'] ?? null);
        try { MemberPhone::normalize($validated['phone_number']); }
        catch (InvalidArgumentException $exception) { throw \Illuminate\Validation\ValidationException::withMessages(['phone_number' => $exception->getMessage()]); }
        $normalized = MemberPhone::normalize($validated['phone_number']);
        $exists = Pelanggan::query()->where('phone_number', $normalized)->when($member, fn ($q) => $q->where('id', '<>', $member->id))->exists();
        if ($exists) throw \Illuminate\Validation\ValidationException::withMessages(['phone_number' => 'Nomor HP sudah digunakan member lain.']);
        return $validated;
    }

    private function memberBelongsToBranch(Pelanggan $member, int $cabangId): bool
    {
        return $member->cabangs()->where('cabang.id', $cabangId)->exists()
            || (int) $member->cabang_id === $cabangId;
    }

    private function normalizeReferralCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));
        return $code === '' ? null : $code;
    }

    private function claimReferralCode(?string $code): ?string
    {
        $code = $this->normalizeReferralCode($code);
        if (!$code) return null;

        $query = DB::table('member_referral_codes')->where('code', $code)->lockForUpdate();

        if (!$query->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'referral_code' => ['Kode referral belum terdaftar di konfigurasi.'],
            ]);
        }

        return $code;
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? $exception->getCode()), ['23000', '23505'], true);
    }
}
