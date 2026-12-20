@php $v = $vendor; @endphp
<div class="row g-2">
  <div class="col-12 col-md-8"><label class="form-label">Nama perusahaan / toko *</label>
    <input class="form-control" name="nama" value="{{ old('nama', $v->nama) }}" required maxlength="150"></div>
  <div class="col-12 col-md-4"><label class="form-label">Tipe *</label>
    <select class="form-select" name="tipe">@foreach(config('procurement.tipe_vendor') as $k => $l)<option value="{{ $k }}" @selected(old('tipe', $v->tipe ?: 'SUPPLIER') === $k)>{{ $l }}</option>@endforeach</select></div>
  <div class="col-12 col-md-6"><label class="form-label">Kategori spesialisasi</label>
    <input class="form-control" name="kategori" value="{{ old('kategori', $v->kategori === 'Default' ? '' : $v->kategori) }}" maxlength="50" placeholder="mis. Kertas, Tinta, ATK"></div>
  <div class="col-12 col-md-6"><label class="form-label">PIC</label>
    <input class="form-control" name="kontak" value="{{ old('kontak', $v->kontak) }}" maxlength="100"></div>
  <div class="col-6"><label class="form-label">Telepon</label>
    <input class="form-control" type="tel" inputmode="tel" name="telepon" value="{{ old('telepon', $v->telepon) }}" maxlength="20"></div>
  <div class="col-6"><label class="form-label">WhatsApp</label>
    <input class="form-control" type="tel" inputmode="tel" name="whatsapp" value="{{ old('whatsapp', $v->whatsapp) }}" maxlength="30" placeholder="08xxxxxxxxxx"></div>
  <div class="col-12 col-md-6"><label class="form-label">Email</label>
    <input class="form-control" type="email" name="email" value="{{ old('email', $v->email) }}" maxlength="120"></div>
  <div class="col-12 col-md-6"><label class="form-label">NPWP</label>
    <input class="form-control" name="npwp" value="{{ old('npwp', $v->npwp) }}" maxlength="30"></div>
  <div class="col-12"><label class="form-label">Alamat lengkap</label>
    <textarea class="form-control" name="alamat" rows="2">{{ old('alamat', $v->alamat) }}</textarea></div>
  <div class="col-6 col-md-4"><label class="form-label">Term of Payment *</label>
    <select class="form-select" name="top_kode">@foreach(config('procurement.top') as $k => $t)<option value="{{ $k }}" @selected(old('top_kode', $v->top_kode ?: 'CASH') === $k)>{{ $t[0] }}</option>@endforeach</select></div>
  <div class="col-6 col-md-4"><label class="form-label">Lead time (hari)</label>
    <input class="form-control" type="number" inputmode="numeric" min="0" max="365" name="lead_time_hari" value="{{ old('lead_time_hari', $v->lead_time_hari ?? 0) }}"></div>
  <div class="col-12 col-md-4"><label class="form-label">Rating manual (1–5) <span class="pp-muted">kosong = otomatis</span></label>
    <input class="form-control" type="number" inputmode="decimal" step="0.1" min="1" max="5" name="rating_manual" value="{{ old('rating_manual', $v->rating_manual) }}"></div>
  <div class="col-12"><label class="form-label">Rekening bank</label>
    <input class="form-control" name="rekening_bank" value="{{ old('rekening_bank', $v->rekening_bank) }}" maxlength="150" placeholder="Bank – no. rekening – atas nama"></div>
  <div class="col-12"><label class="form-label">Catatan</label>
    <textarea class="form-control" name="catatan" rows="2">{{ old('catatan', $v->catatan) }}</textarea></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="status" value="1" id="vStatus{{ $v->id ?? 'baru' }}" @checked(old('status', $v->exists ? $v->status : true))>
    <label class="form-check-label" for="vStatus{{ $v->id ?? 'baru' }}">Vendor aktif</label></div></div>
</div>
