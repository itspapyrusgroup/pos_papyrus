@extends('layouts.app')

@section('title', $role->exists ? 'Edit Role User' : 'Tambah Role User')

@section('content')
@php
    $user = auth()->user();
    $canCreateRole = $user?->hasPermission('konfigurasi.role_user.create') ?? false;
    $canUpdateRole = $user?->hasPermission('konfigurasi.role_user.update') ?? false;
    $canSubmit = $role->exists ? $canUpdateRole : $canCreateRole;
@endphp
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Konfigurasi</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('konfigurasi.role-karyawan') }}">Role User</a></li>
                <li class="breadcrumb-item active">{{ $role->exists ? 'Edit' : 'Tambah' }}</li>
            </ol>
        </nav>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form action="{{ $role->exists ? route('konfigurasi.role-karyawan.update', $role) : route('konfigurasi.role-karyawan.store') }}" method="POST">
    @csrf
    @if($role->exists)
        @method('PUT')
    @endif

    <div class="card mb-3">
        <div class="card-body row g-3">
            <div class="col-md-6">
                <label class="form-label">Nama Role</label>
                <input type="text" name="nama" class="form-control" required value="{{ old('nama', $role->nama) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="1" @selected(old('status', $role->status ?? true))>Aktif</option>
                    <option value="0" @selected(!old('status', $role->status ?? true))>Nonaktif</option>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Deskripsi</label>
                <textarea name="deskripsi" class="form-control" rows="2">{{ old('deskripsi', $role->deskripsi) }}</textarea>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="mb-0">Permission</h5>
                <div class="d-flex align-items-center gap-2" style="max-width: 360px; width: 100%;">
                    <input type="text" id="filterPermissionInput" class="form-control form-control-sm" placeholder="🔍 Cari modul / permission (contoh: input order, pos, kasir)...">
                    <button type="button" id="clearFilterBtn" class="btn btn-sm btn-outline-secondary d-none">Reset</button>
                </div>
            </div>
            <div class="row" id="permissionGrid">
                @foreach($permissionsByModule as $module => $items)
                    @php
                        $moduleTitle = str_replace('_', ' ', strtoupper($module));
                        if ($module === 'pos.input_order') {
                            $moduleTitle = 'POS - INPUT ORDER';
                        } elseif ($module === 'pos.transaksi') {
                            $moduleTitle = 'POS - TRANSAKSI PENJUALAN';
                        }
                    @endphp
                    <div class="col-md-4 mb-3 permission-module-card" data-module="{{ strtolower($moduleTitle . ' ' . $module) }}">
                        <div class="border rounded p-3 h-100 bg-white">
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                <h6 class="mb-0 text-primary fw-bold font-13">{{ $moduleTitle }}</h6>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none select-all-module-btn" style="font-size: 11px;">
                                    Pilih Semua
                                </button>
                            </div>
                            @foreach($items as $permission)
                                <div class="form-check permission-item-row" data-label="{{ strtolower($permission->label . ' ' . $permission->kode) }}">
                                    <input class="form-check-input module-permission-checkbox" type="checkbox" name="permissions[]"
                                           id="permission_{{ $permission->id }}"
                                           value="{{ $permission->id }}"
                                           @checked(in_array($permission->id, old('permissions', $selectedPermissions), true))>
                                    <label class="form-check-label font-13" for="permission_{{ $permission->id }}">
                                        {{ $permission->label }}
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <div id="noPermissionMatch" class="alert alert-info d-none text-center my-3">
                Tidak ada modul atau permission yang cocok dengan kata kunci pencarian.
            </div>
        </div>
    </div>

    <div class="mt-3">
        @if($canSubmit)
            <button class="btn btn-primary" type="submit">Simpan</button>
        @endif
        <a href="{{ route('konfigurasi.role-karyawan') }}" class="btn btn-outline-secondary">Batal</a>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('filterPermissionInput');
    const clearBtn = document.getElementById('clearFilterBtn');
    const cards = document.querySelectorAll('.permission-module-card');
    const noMatch = document.getElementById('noPermissionMatch');

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const query = this.value.trim().toLowerCase();
            clearBtn.classList.toggle('d-none', !query);
            let visibleCount = 0;

            cards.forEach(card => {
                const moduleName = card.getAttribute('data-module') || '';
                const items = card.querySelectorAll('.permission-item-row');
                let cardMatched = moduleName.includes(query);
                let hasVisibleItem = false;

                items.forEach(item => {
                    const label = item.getAttribute('data-label') || '';
                    if (cardMatched || label.includes(query)) {
                        item.classList.remove('d-none');
                        hasVisibleItem = true;
                    } else {
                        item.classList.add('d-none');
                    }
                });

                if (cardMatched || hasVisibleItem) {
                    card.classList.remove('d-none');
                    visibleCount++;
                } else {
                    card.classList.add('d-none');
                }
            });

            if (noMatch) {
                noMatch.classList.toggle('d-none', visibleCount > 0);
            }
        });

        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            searchInput.focus();
        });
    }

    document.querySelectorAll('.select-all-module-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const card = this.closest('.permission-module-card');
            if (!card) return;
            const checkboxes = card.querySelectorAll('.module-permission-checkbox');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);
            checkboxes.forEach(cb => {
                cb.checked = !allChecked;
            });
            this.textContent = allChecked ? 'Pilih Semua' : 'Batal Semua';
        });
    });
});
</script>
@endsection
