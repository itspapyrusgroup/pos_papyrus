@php $f = $formId; @endphp
<td style="width:70px"><input form="{{ $f }}" type="number" name="level" min="1" max="9" class="form-control" value="{{ $a?->level }}" required></td>
<td><input form="{{ $f }}" type="number" step="0.01" min="0" name="min_nominal" class="form-control" value="{{ $a?->min_nominal ?? 0 }}" required></td>
<td><input form="{{ $f }}" type="number" step="0.01" min="0" name="max_nominal" class="form-control" value="{{ $a?->max_nominal }}" placeholder="tanpa batas"></td>
<td><select form="{{ $f }}" name="role_id" class="form-select"><option value="">—</option>@foreach($roles as $r)<option value="{{ $r->id }}" @selected($a && (int) $a->role_id === $r->id)>{{ $r->nama }}</option>@endforeach</select></td>
<td><select form="{{ $f }}" name="user_id" class="form-select"><option value="">—</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($a && (int) $a->user_id === $u->id)>{{ $u->name }}</option>@endforeach</select></td>
<td><select form="{{ $f }}" name="perusahaan_id" class="form-select"><option value="">Semua</option>@foreach($perusahaan as $p)<option value="{{ $p->id }}" @selected($a && (int) $a->perusahaan_id === $p->id)>{{ $p->kode }}</option>@endforeach</select></td>
<td><select form="{{ $f }}" name="kategori_budget_id" class="form-select"><option value="">Semua</option>@foreach($kategori as $k)<option value="{{ $k->id }}" @selected($a && (int) $a->kategori_budget_id === $k->id)>{{ $k->nama }}</option>@endforeach</select></td>
<td><input form="{{ $f }}" type="hidden" name="status" value="0"><input form="{{ $f }}" class="form-check-input" type="checkbox" name="status" value="1" @checked(!$a || $a->status)></td>
