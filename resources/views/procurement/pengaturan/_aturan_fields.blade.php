@php $f = $formId; @endphp
<div class="col-6 col-md-2"><label class="form-label" for="{{ $f }}_level">Level</label>
  <input form="{{ $f }}" id="{{ $f }}_level" type="number" name="level" min="1" max="9" class="form-control" value="{{ $a?->level }}" required></div>
<div class="col-6 col-md-2"><label class="form-label" for="{{ $f }}_min">Min (Rp)</label>
  <input form="{{ $f }}" id="{{ $f }}_min" type="number" step="0.01" min="0" name="min_nominal" class="form-control" value="{{ $a?->min_nominal ?? 0 }}" required></div>
<div class="col-6 col-md-2"><label class="form-label" for="{{ $f }}_max">Maks (Rp)</label>
  <input form="{{ $f }}" id="{{ $f }}_max" type="number" step="0.01" min="0" name="max_nominal" class="form-control" value="{{ $a?->max_nominal }}" placeholder="tanpa batas"></div>
<div class="col-6 col-md-2"><label class="form-label" for="{{ $f }}_role">Role</label>
  <select form="{{ $f }}" id="{{ $f }}_role" name="role_id" class="form-select"><option value="">—</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected($a && (int) $a->role_id === $r->id)>{{ $r->nama }}</option>@endforeach</select></div>
<div class="col-6 col-md-2"><label class="form-label" for="{{ $f }}_user">User khusus</label>
  <select form="{{ $f }}" id="{{ $f }}_user" name="user_id" class="form-select"><option value="">—</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($a && (int) $a->user_id === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
<div class="col-6 col-md-2"><label class="form-label" for="{{ $f }}_perusahaan">Badan usaha</label>
  <select form="{{ $f }}" id="{{ $f }}_perusahaan" name="perusahaan_id" class="form-select"><option value="">Semua</option>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected($a && (int) $a->perusahaan_id === $p->id)>{{ $p->kode }}</option>@endforeach</select></div>
<div class="col-6 col-md-3"><label class="form-label" for="{{ $f }}_kategori">Kategori budget</label>
  <select form="{{ $f }}" id="{{ $f }}_kategori" name="kategori_budget_id" class="form-select"><option value="">Semua</option>@foreach($kategori as $k)<option value="{{ $k->id }}" @selected($a && (int) $a->kategori_budget_id === $k->id)>{{ $k->nama }}</option>@endforeach</select></div>
<div class="col-6 col-md-3 d-flex align-items-end">
  <div class="form-check mb-2">
    <input form="{{ $f }}" type="hidden" name="status" value="0">
    <input form="{{ $f }}" class="form-check-input" type="checkbox" id="{{ $f }}_status" name="status" value="1" @checked(!$a || $a->status)>
    <label class="form-check-label" for="{{ $f }}_status">Aktif</label>
  </div>
</div>
