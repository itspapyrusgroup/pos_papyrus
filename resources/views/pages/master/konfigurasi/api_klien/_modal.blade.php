<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ $aksi }}" class="modal-content">
            @csrf
            @if($k) @method('PUT') @endif
            <div class="modal-header"><h5 class="modal-title">{{ $judul }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Nama Aplikasi</label>
                    <input type="text" name="nama" class="form-control" maxlength="100" value="{{ $k?->nama }}" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Cabang yang boleh dibaca</label>
                    <select name="cabang_ids[]" class="form-select" multiple size="6">
                        @foreach($cabangList as $c)
                            <option value="{{ $c->id }}" @selected($k && in_array($c->id, $k->cabangDiizinkan() ?? [], true))>{{ $c->nama }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Kosongkan untuk semua cabang. Tahan Ctrl untuk memilih lebih dari satu.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Kedaluwarsa (opsional)</label>
                    <input type="date" name="kedaluwarsa_pada" class="form-control" value="{{ $k?->kedaluwarsa_pada?->format('Y-m-d') }}">
                </div>
                @if($k)
                    <div class="form-check"><input type="hidden" name="aktif" value="0"><input class="form-check-input" type="checkbox" name="aktif" value="1" id="aktif{{ $k->id }}" @checked($k->aktif)><label class="form-check-label" for="aktif{{ $k->id }}">Aktif</label></div>
                @else
                    <div class="form-text">Token ditampilkan sekali setelah disimpan.</div>
                @endif
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan</button></div>
        </form>
    </div>
</div>
