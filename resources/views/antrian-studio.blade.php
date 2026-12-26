@extends('layouts.app')

@section('title', 'Antrian Studio')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Studio</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item active">Daftar Antrian Studio</li>
                </ol>
            </nav>
        </div>
    </div>

    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <strong>Cabang Aktif:</strong> {{ $activeCabang?->nama ?? '-' }}
        </div>
        @if(($cabangTersedia ?? collect())->count() > 1)
            <form method="POST" action="{{ route('active-cabang.update') }}" class="d-flex align-items-center gap-2">
                @csrf
                <label class="mb-0 small">Switch Cabang:</label>
                <select name="active_cabang_id" class="form-select form-select-sm">
                    @foreach($cabangTersedia as $cabangOption)
                        <option value="{{ $cabangOption->id }}" @selected((int) $cabangOption->id === (int) ($cabangDefaultId ?? 0))>
                            {{ $cabangOption->nama }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-primary">Terapkan</button>
            </form>
        @endif
    </div>

    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <strong>Studio Aktif:</strong>
            @php
                $studioAktif = ($studios ?? collect())->firstWhere('id', (int) ($selectedStudioId ?? 0));
            @endphp
            <span id="studio_aktif_label">{{ $studioAktif?->nama ?? '-' }}</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <label class="mb-0 small">Pilih Studio:</label>
            <select class="form-select form-select-sm" id="filter_studio_id" style="min-width: 240px;">
                @foreach(($studios ?? collect()) as $studio)
                    <option value="{{ $studio->id }}" @selected((int) $studio->id === (int) ($selectedStudioId ?? 0))>
                        {{ $studio->nama }}
                    </option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="alert alert-secondary d-flex flex-wrap align-items-center gap-2 mb-3" id="digicam_panel">
        <strong>Digicam:</strong>
        <span id="digicam_status" class="badge bg-secondary">Memeriksa pendamping lokal…</span>
        @if(auth()->user()?->permissions()->contains('kode', 'studio.digicam.manage'))
            <button type="button" class="btn btn-sm btn-outline-primary" id="btn_source_folder">Pilih Folder Sumber</button>
            <button type="button" class="btn btn-sm btn-outline-primary" id="btn_destination_folder">Pilih Folder Tujuan</button>
        @endif
        <small class="text-muted" id="digicam_folder_info">Folder belum dipilih.</small>
        <small class="w-100 text-muted" id="digicam_copy_info">Mulai sesi foto untuk menyalin hasil Digicam.</small>
        <small class="w-100 text-muted">Foto masuk ke Foto Studio/Tahun/Bulan/Tanggal/No KO Nama Customer (Fotografer - Studio) saat sesi aktif.</small>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label">Tanggal Antrian</label>
                    <input type="date" id="filter_tanggal_antrian" class="form-control" value="{{ $tanggalAntrian }}">
                </div>
                <div class="col-md-6">
                    <button type="button" class="btn btn-outline-secondary w-100" id="btn_refresh_board">Muat Data</button>
                </div>
                {{-- <div class="col-md-12">
                    <a href="{{ route('antrian-studio.display.customer', ['tanggal_antrian' => $tanggalAntrian, 'cabang_id' => $cabangDefaultId]) }}"
                        target="_blank" class="btn btn-dark w-100">
                        Buka Display Customer (Fullscreen)
                    </a>
                </div>
                <div class="col-md-12">
                    <a href="{{ route('antrian-studio.audio-announcer', ['tanggal_antrian' => $tanggalAntrian, 'cabang_id' => $cabangDefaultId]) }}"
                        target="_blank" class="btn btn-outline-dark w-100">
                        Buka Audio Announcer (PC SPV)
                    </a>
                </div> --}}
                <div class="col-md-12">
                    <small class="text-muted">
                        Warna baris: <span class="badge bg-success">Hijau</span> mulai foto,
                        <span class="badge bg-danger">Merah</span> selesai foto,
                        <span class="badge bg-warning text-dark">Oranye</span> siap dipanggil.
                    </small>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 align-items-start">
        <div class="col-xl-6">
            <div class="row g-3" id="studio_board"></div>
        </div>
        <div class="col-xl-6 d-none" id="queue_detail_column">
            <div class="card mb-3" id="queue_detail_card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Detail Antrian yang Dipanggil</strong>
                    <button type="button" class="btn-close" id="btn_close_queue_detail" aria-label="Tutup"></button>
                </div>
                <div class="card-body" id="queue_detail_card_body"></div>
            </div>
        </div>
    </div>

    {{-- Toast Container untuk Notifikasi Antrian Baru (Stack di Pojok Kanan) --}}
    <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090; margin-top: 55px;" id="queueToastContainer"></div>

    <div class="modal fade" id="modalTrackingKo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Tracking Order Dari Studio</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="modal_tracking_ko_body"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const URL_BOARD = @json(route('antrian-studio.board'));
            const URL_STREAM = @json(route('antrian-studio.stream'));
            const URL_CALL = @json(url('/antrian-studio'));
            const URL_TRACKING_DETAIL_BASE = @json(url('/antrian-studio'));
            const URL_TRACKING_TOGGLE_BASE = @json(url('/antrian-studio'));
            const DIGICAM_BRIDGE_URL = 'http://127.0.0.1:18765/status';
            let boardData = @json($boardData ?? []);
            let lastBoardSignature = '';
            let currentTrackingQueueId = null;
            let lockedDetailQueueId = null;
            let eventSource = null;
            let fallbackPollingId = null;
            let isSseConnected = false;
            let lastKnownQueueId = 0;
            let sourceDirectoryHandle = null;
            let destinationDirectoryHandle = null;
            let digicamRunning = false;
            let folderScanBusy = false;
            const processedPhotoKeys = new Set();
            const sourceBaselineFiles = new Map();
            const PHOTO_FOLDER_DB_NAME = 'pos-papyrus-studio';
            const PHOTO_FOLDER_STORE_NAME = 'photo-folders';
            const monthNamesId = [
                'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
                'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'
            ];
            (boardData || []).forEach(st => {
                (st.items || []).forEach(it => {
                    if (parseInt(it.id, 10) > lastKnownQueueId) lastKnownQueueId = parseInt(it.id, 10);
                });
            });

            const modalTrackingKo = new bootstrap.Modal(document.getElementById('modalTrackingKo'));

            function playQueueChime() {
                try {
                    const AudioContextClass = window.AudioContext || window.webkitAudioContext;
                    if (!AudioContextClass) return;
                    const ctx = new AudioContextClass();
                    const now = ctx.currentTime;
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(523.25, now);
                    osc.frequency.setValueAtTime(659.25, now + 0.12);
                    osc.frequency.setValueAtTime(783.99, now + 0.24);
                    gain.gain.setValueAtTime(0.25, now);
                    gain.gain.exponentialRampToValueAtTime(0.01, now + 0.6);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(now);
                    osc.stop(now + 0.6);
                } catch (e) {}
            }

            function notifyNewQueue(item) {
                playQueueChime();

                const toastId = 'toast-queue-' + (item.id || Date.now()) + '-' + Math.floor(Math.random() * 1000);
                const catatanHtml = item.catatan ? `
                    <div class="mt-2 p-2 bg-light rounded border text-start">
                        <strong class="text-primary small"><i class="bi bi-chat-left-text me-1"></i>Catatan:</strong>
                        <div class="text-dark small fst-italic mt-1">${escapeHtml(item.catatan)}</div>
                    </div>` : '';

                const toastHtml = `
                    <div id="${toastId}" class="toast shadow-lg border-primary mb-2" role="alert" aria-live="assertive" aria-atomic="true" data-bs-autohide="false" style="min-width: 310px; max-width: 360px;">
                        <div class="toast-header bg-primary text-white py-2">
                            <i class="bi bi-bell-fill me-2"></i>
                            <strong class="me-auto text-truncate">${escapeHtml(item.studio_nama || 'Studio')} (#${item.nomor_antrian})</strong>
                            <small class="text-white-50">${item.waktu || 'Baru'}</small>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
                        </div>
                        <div class="toast-body bg-white text-dark py-2">
                            <div class="small mb-1">
                                <span class="text-muted">No KO:</span> <strong class="text-dark">${escapeHtml(item.no_ko || '-')}</strong>
                            </div>
                            <div class="small mb-1">
                                <span class="text-muted">Pelanggan:</span> <strong class="text-dark">${escapeHtml(item.nama_pelanggan || '-')}</strong>
                            </div>
                            ${catatanHtml}
                            <div class="mt-2 pt-2 border-top text-end">
                                <button type="button" class="btn btn-sm btn-primary px-3" data-bs-dismiss="toast">
                                    <i class="bi bi-check-lg me-1"></i>OK
                                </button>
                            </div>
                        </div>
                    </div>
                `;

                $('#queueToastContainer').append(toastHtml);

                const toastEl = document.getElementById(toastId);
                if (toastEl) {
                    const bsToast = new bootstrap.Toast(toastEl, { autohide: false });
                    bsToast.show();

                    toastEl.addEventListener('hidden.bs.toast', function () {
                        toastEl.remove();
                    });
                }
            }

            function csrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            }

            function escapeHtml(value) {
                const div = document.createElement('div');
                div.textContent = value ?? '';
                return div.innerHTML;
            }

            function openPhotoFolderDatabase() {
                return new Promise((resolve, reject) => {
                    const request = indexedDB.open(PHOTO_FOLDER_DB_NAME, 1);
                    request.onupgradeneeded = () => {
                        if (!request.result.objectStoreNames.contains(PHOTO_FOLDER_STORE_NAME)) {
                            request.result.createObjectStore(PHOTO_FOLDER_STORE_NAME);
                        }
                    };
                    request.onsuccess = () => resolve(request.result);
                    request.onerror = () => reject(request.error);
                });
            }

            async function savePhotoFolderState() {
                const database = await openPhotoFolderDatabase();
                try {
                    await new Promise((resolve, reject) => {
                        const transaction = database.transaction(PHOTO_FOLDER_STORE_NAME, 'readwrite');
                        transaction.objectStore(PHOTO_FOLDER_STORE_NAME).put({
                            source: sourceDirectoryHandle,
                            destination: destinationDirectoryHandle,
                            sourceBaselineFiles: Array.from(sourceBaselineFiles.entries()),
                        }, 'selection');
                        transaction.oncomplete = resolve;
                        transaction.onerror = () => reject(transaction.error);
                        transaction.onabort = () => reject(transaction.error);
                    });
                } finally {
                    database.close();
                }
            }

            async function restorePhotoFolderState() {
                try {
                    const database = await openPhotoFolderDatabase();
                    const saved = await new Promise((resolve, reject) => {
                        const transaction = database.transaction(PHOTO_FOLDER_STORE_NAME, 'readonly');
                        const request = transaction.objectStore(PHOTO_FOLDER_STORE_NAME).get('selection');
                        request.onsuccess = () => resolve(request.result);
                        request.onerror = () => reject(request.error);
                    });
                    database.close();
                    if (!saved) return;

                    sourceDirectoryHandle = saved.source || null;
                    destinationDirectoryHandle = saved.destination || null;
                    sourceBaselineFiles.clear();
                    for (const [name, signature] of saved.sourceBaselineFiles || []) {
                        sourceBaselineFiles.set(name, signature);
                    }
                    updatePhotoFolderLabel();
                    if (sourceDirectoryHandle || destinationDirectoryHandle) {
                        $('#digicam_copy_info').text('Folder dipulihkan. Jika izin kedaluwarsa, pilih folder terkait sekali lagi.');
                    }
                    scanDigicamPhotos();
                } catch (error) {
                    console.warn('Tidak dapat memulihkan folder foto:', error);
                    $('#digicam_copy_info').text('Pilihan folder tidak dapat dipulihkan. Pilih folder sumber dan tujuan lagi.');
                }
            }

            async function choosePhotoFolder(kind) {
                if (!window.showDirectoryPicker) {
                    Swal.fire({ icon: 'error', title: 'Browser tidak mendukung', text: 'Gunakan Chrome atau Edge versi terbaru untuk memilih folder.' });
                    return;
                }
                try {
                    const handle = await window.showDirectoryPicker({ mode: 'readwrite' });
                    if (kind === 'source') {
                        sourceDirectoryHandle = handle;
                        sourceBaselineFiles.clear();
                        for await (const [name, entry] of handle.entries()) {
                            if (entry.kind === 'file') {
                                const file = await entry.getFile();
                                sourceBaselineFiles.set(name, `${file.size}:${file.lastModified}`);
                            }
                        }
                    } else {
                        if (sourceDirectoryHandle && await sourceDirectoryHandle.isSameEntry(handle)) {
                            Swal.fire({ icon: 'warning', title: 'Folder sama', text: 'Folder sumber dan tujuan harus berbeda.' });
                            return;
                        }
                        destinationDirectoryHandle = handle;
                    }
                    await savePhotoFolderState();
                    updatePhotoFolderLabel();
                    scanDigicamPhotos();
                } catch (error) {
                    if (error?.name !== 'AbortError') {
                        Swal.fire({ icon: 'error', title: 'Gagal memilih folder', text: error?.message || 'Izin folder tidak diberikan.' });
                    }
                }
            }

            function updatePhotoFolderLabel() {
                const source = sourceDirectoryHandle?.name || 'belum dipilih';
                const destination = destinationDirectoryHandle?.name || 'belum dipilih';
                $('#digicam_folder_info').text(`Sumber: ${source} · Tujuan: ${destination}`);
            }

            async function refreshDigicamStatus() {
                try {
                    const response = await fetch(DIGICAM_BRIDGE_URL, { cache: 'no-store' });
                    const status = await response.json();
                    digicamRunning = response.ok && status.digicamRunning === true;
                    $('#digicam_status')
                        .toggleClass('bg-success', digicamRunning)
                        .toggleClass('bg-danger', !digicamRunning)
                        .text(digicamRunning ? 'Terdeteksi' : 'Tidak terdeteksi');
                } catch (_) {
                    digicamRunning = false;
                    $('#digicam_status').removeClass('bg-success').addClass('bg-danger').text('Pendamping tidak aktif');
                }
                scanDigicamPhotos();
            }

            async function ensureDirectoryPermission(handle) {
                return await handle.queryPermission({ mode: 'readwrite' }) === 'granted';
            }

            function safeFolderName(value, fallback = '-') {
                const safe = String(value || '')
                    .replace(/[<>:"/\\|?*]/g, '_')
                    .trim()
                    .replace(/[. ]+$/g, '');
                return safe || fallback;
            }

            async function destinationKoFolder(queue) {
                const now = new Date();
                const year = String(now.getFullYear());
                const monthNumber = String(now.getMonth() + 1).padStart(2, '0');
                const monthFolder = `${monthNumber}. ${monthNamesId[now.getMonth()]}`;
                const dayFolder = `${String(now.getDate()).padStart(2, '0')}-${monthNumber}-${year}`;

                const yearHandle = await destinationDirectoryHandle.getDirectoryHandle(year, { create: true });
                const monthHandle = await yearHandle.getDirectoryHandle(monthFolder, { create: true });
                const dayHandle = await monthHandle.getDirectoryHandle(dayFolder, { create: true });
                const koFolderName = safeFolderName(
                    `${queue.no_ko} ${queue.nama_pelanggan} (${queue.photographer_name || '-'} - ${queue.studio_nama || '-'})`,
                    safeFolderName(queue.no_ko, 'KO')
                );

                return dayHandle.getDirectoryHandle(koFolderName, { create: true });
            }

            async function nextPhotoFileName(directoryHandle, baseName, extension) {
                let sequence = 0;
                while (true) {
                    const suffix = sequence === 0 ? '' : String(sequence).padStart(3, '0');
                    const candidate = `${baseName}${suffix}${extension}`;
                    try {
                        await directoryHandle.getFileHandle(candidate);
                        sequence++;
                    } catch (error) {
                        if (error?.name === 'NotFoundError') return candidate;
                        if (error?.name === 'TypeMismatchError') {
                            sequence++;
                            continue;
                        }
                        throw error;
                    }
                }
            }

            async function scanDigicamPhotos() {
                if (folderScanBusy || !digicamRunning || !sourceDirectoryHandle || !destinationDirectoryHandle) return;
                const activeQueue = (boardData || []).flatMap((studio) => studio.items || [])
                    .find((item) => item.start_at && !item.end_at && item.no_ko && item.no_ko !== '-');
                if (!activeQueue) {
                    $('#digicam_copy_info').text('Mulai sesi foto untuk menyalin hasil Digicam.');
                    return;
                }
                folderScanBusy = true;
                try {
                    const sourceAllowed = await ensureDirectoryPermission(sourceDirectoryHandle);
                    const destinationAllowed = await ensureDirectoryPermission(destinationDirectoryHandle);
                    if (!sourceAllowed || !destinationAllowed) {
                        $('#digicam_copy_info').text('Izin baca dan tulis folder belum diberikan.');
                        return;
                    }
                    const koHandle = await destinationKoFolder(activeQueue);
                    const koPart = safeFolderName(activeQueue.no_ko, 'KO');
                    const photographerPart = safeFolderName(activeQueue.photographer_name, 'Fotografer');
                    const studioPart = safeFolderName(activeQueue.studio_nama, 'Studio');
                    const photoBaseName = `${koPart}(${photographerPart}-${studioPart})`;
                    const extensions = new Set(['.jpg', '.jpeg', '.png', '.tif', '.tiff', '.nef', '.nrw', '.heic']);
                    for await (const [name, entry] of sourceDirectoryHandle.entries()) {
                        if (entry.kind !== 'file') continue;
                        const ext = name.includes('.') ? name.slice(name.lastIndexOf('.')).toLowerCase() : '';
                        if (!extensions.has(ext)) continue;
                        const file = await entry.getFile();
                        const signature = `${file.size}:${file.lastModified}`;
                        if (sourceBaselineFiles.get(name) === signature) continue;
                        const key = `${name}:${file.size}:${file.lastModified}`;
                        if (processedPhotoKeys.has(key)) continue;
                        await new Promise((resolve) => setTimeout(resolve, 800));
                        const stableFile = await entry.getFile();
                        if (stableFile.size !== file.size || stableFile.lastModified !== file.lastModified) continue;
                        const targetName = await nextPhotoFileName(koHandle, photoBaseName, ext);
                        const targetHandle = await koHandle.getFileHandle(targetName, { create: true });
                        const writable = await targetHandle.createWritable();
                        await writable.write(await stableFile.arrayBuffer());
                        await writable.close();
                        processedPhotoKeys.add(key);
                        sourceBaselineFiles.set(name, signature);
                        $('#digicam_copy_info').text(`Tersalin: ${name} → ${targetName}`);
                    }
                } catch (error) {
                    console.warn('Pemantauan foto Digicam:', error);
                    $('#digicam_copy_info').text(`Gagal menyalin foto: ${error?.message || 'periksa izin folder'}`);
                } finally {
                    folderScanBusy = false;
                }
            }

            function currentTanggal() {
                return $('#filter_tanggal_antrian').val();
            }

            function currentStudioId() {
                return parseInt($('#filter_studio_id').val() || '0', 10);
            }

            function rowClass(color) {
                if (color === 'red') {
                    return 'table-danger';
                }
                if (color === 'green') {
                    return 'table-success';
                }
                if (color === 'orange') {
                    return 'table-warning';
                }
                return '';
            }

            function renderBoard(data) {
                const board = $('#studio_board');
                board.empty();

                (data || []).forEach((studio) => {
                    const activeQueueId = (studio.items || []).find((item) => item.start_at && !item.end_at)?.id || null;
                    const rows = (studio.items || []).map((item) => `
                        <tr class="${rowClass(item.color)}">
                            <td>${item.nomor_antrian}</td>
                            <td><button type="button" class="btn btn-link btn-sm p-0 btn-open-tracking" data-id="${item.id}">${escapeHtml(item.no_ko || '-')}</button></td>
                            <td>
                                <button type="button" class="btn btn-link btn-sm p-0 text-start btn-open-tracking" data-id="${item.id}">${escapeHtml(item.nama_pelanggan || '-')}</button>
                                ${item.catatan ? `<div class="small text-muted fst-italic mt-1"><i class="bi bi-chat-left-dots text-primary me-1"></i>${escapeHtml(item.catatan)}</div>` : ''}
                            </td>
                            <td>${escapeHtml(item.photographer_name || '-')}</td>
                            <td><span class="queue-timer" data-seconds="${parseInt(item.duration_seconds || 0, 10)}" data-running="${item.start_at && !item.end_at ? '1' : '0'}">${formatSeconds(item.duration_seconds || 0)}</span></td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-secondary btn-detail" data-id="${item.id}" ${activeQueueId && parseInt(item.id, 10) !== parseInt(activeQueueId, 10) ? 'disabled title="Detail sesi aktif terkunci sampai End"' : ''}>Lihat Detail</button>
                                    ${!item.start_at ? `<button type="button" class="btn btn-outline-primary btn-call" data-id="${item.id}" ${activeQueueId ? 'disabled title="Selesaikan sesi aktif terlebih dahulu"' : ''}>Panggil</button>` : ''}
                                    ${!item.start_at ? `<button type="button" class="btn btn-outline-warning btn-start" data-id="${item.id}" ${activeQueueId ? 'disabled title="Selesaikan sesi aktif terlebih dahulu"' : ''}>Start</button>` : ''}
                                    ${item.start_at && !item.end_at ? `<button type="button" class="btn btn-outline-success btn-end" data-id="${item.id}">End</button>` : ''}
                                </div>
                            </td>
                        </tr>
                    `).join('');

                    const html = `
                        <div class="col-12">
                            <div class="card h-100">
                                <div class="card-header bg-light"><strong>${escapeHtml(studio.studio_nama)}</strong></div>
                                <div class="card-body p-2">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover mb-0">
                                            <thead>
                                                <tr>
                                                    <th>No</th>
                                                    <th>No KO</th>
                                                    <th>Nama</th>
                                                    <th>Fotografer</th>
                                                    <th>Durasi</th>
                                                    <th class="text-end">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                ${rows || `<tr><td colspan="6" class="text-center text-muted py-3">Belum ada antrian</td></tr>`}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;

                    board.append(html);
                });

                updateVisibleTimers();
            }

            function formatSeconds(totalSeconds) {
                const sec = Math.max(0, parseInt(totalSeconds || 0, 10));
                const h = String(Math.floor(sec / 3600)).padStart(2, '0');
                const m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
                const s = String(sec % 60).padStart(2, '0');
                return `${h}:${m}:${s}`;
            }

            function updateVisibleTimers() {
                $('.queue-timer').each(function () {
                    const $el = $(this);
                    let sec = parseInt($el.attr('data-seconds') || '0', 10);
                    if ($el.attr('data-running') === '1') {
                        sec += 1;
                        $el.attr('data-seconds', String(sec));
                    }
                    $el.text(formatSeconds(sec));
                });
            }

            function boardSignature(data) {
                return JSON.stringify((data || []).map((studio) => ({
                    studio_id: studio.studio_id,
                    items: (studio.items || []).map((item) => ({
                        id: item.id,
                        nomor_antrian: item.nomor_antrian,
                        status: item.status,
                        color: item.color,
                        is_ready: item.is_ready,
                        start_at: item.start_at,
                        end_at: item.end_at,
                        task_summary: item.task_summary,
                    })),
                })));
            }

            function setBoardData(nextBoard, forceRender = false) {
                const next = nextBoard || [];
                if (lockedDetailQueueId) {
                    const lockedQueueStillActive = next.some((studio) =>
                        (studio.items || []).some((item) =>
                            parseInt(item.id, 10) === lockedDetailQueueId && item.start_at && !item.end_at
                        )
                    );
                    if (!lockedQueueStillActive) {
                        lockedDetailQueueId = null;
                        $('#btn_close_queue_detail').prop('disabled', false).removeAttr('title');
                        $('#queue_detail_column').addClass('d-none');
                    }
                }
                const signature = boardSignature(next);
                if (!forceRender && signature === lastBoardSignature) {
                    return false;
                }

                boardData = next;
                lastBoardSignature = signature;
                renderBoard(boardData);
                return true;
            }

            function postAction(url, successCb) {
                $.ajax({
                    url,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken() },
                    data: {
                        tanggal_antrian: currentTanggal(),
                        studio_id: currentStudioId(),
                    },
                }).done((response) => {
                    setBoardData(response.board || [], true);
                    if (typeof successCb === 'function') {
                        successCb(response);
                    } else {
                        Swal.fire({ icon: 'success', title: 'Berhasil', text: response.message || 'Berhasil.' });
                    }
                }).fail((xhr) => {
                    const message = xhr.responseJSON?.message || 'Aksi gagal diproses.';
                    Swal.fire({ icon: 'error', title: 'Gagal', text: message });
                });
            }

            function refreshBoard() {
                $.get(URL_BOARD, { tanggal_antrian: currentTanggal() })
                    .done((response) => {
                        boardData = response.board || [];
                        renderBoard(boardData);
                    })
                    .fail(() => {
                        Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal memuat board antrian.' });
                    });
            }

            function renderTrackingModal(payload) {
                const queue = payload?.queue || {};
                const groups = payload?.groups || [];

                const groupsHtml = groups.map((group, groupIndex) => {
                    const rows = (group.paket_items || []).map((item, idx) => `
                        <tr>
                            <td>${idx + 1}</td>
                            <td>${escapeHtml(item.nama || '-')}</td>
                            <td>${escapeHtml(item.kategori || '-')}</td>
                            <td>${escapeHtml(item.tracking_nama || '-')}</td>
                            <td>${item.qty || 0}</td>
                            <td>${item.total_qty || 0}</td>
                            <td>
                                ${item.can_update ? `
                                    <div class="form-check d-inline-flex align-items-center gap-2">
                                        <input class="form-check-input tracking-check"
                                               type="checkbox"
                                               data-antrian-id="${queue.antrian_studio_id}"
                                               data-order-item-id="${group.order_item_id}"
                                               data-produk-id="${item.produk_id}"
                                               ${item.is_checked ? 'checked' : ''}>
                                        <label class="form-check-label">Selesai</label>
                                    </div>
                                ` : `
                                    <div class="form-check d-inline-flex align-items-center gap-2">
                                        <input class="form-check-input" type="checkbox" disabled ${item.is_checked ? 'checked' : ''}>
                                        <label class="form-check-label text-muted">Read only</label>
                                    </div>
                                `}
                                ${item.checked_by ? `<div class="small text-muted mt-1">Oleh ${escapeHtml(item.checked_by)}${item.checked_at ? ' | ' + escapeHtml(item.checked_at) : ''}</div>` : ''}
                            </td>
                        </tr>
                    `).join('');

                    return `
                        <div class="card mb-3">
                            <div class="card-header bg-light">
                                <strong>Paket ${groupIndex + 1}: ${escapeHtml(group.paket_nama || '-')}</strong>
                                <span class="text-muted ms-2">Qty Pesanan: ${group.order_qty || 0}</span>
                            </div>
                            <div class="card-body table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Item Pekerjaan</th>
                                            <th>Kategori</th>
                                            <th>Tracking</th>
                                            <th>Qty Paket</th>
                                            <th>Qty Total</th>
                                            <th>Update</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${rows || '<tr><td colspan="7" class="text-center text-muted">Tidak ada item paket.</td></tr>'}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                }).join('');

                $('#modal_tracking_ko_body').html(`
                    <div class="mb-2"><strong>No KO:</strong> ${escapeHtml(queue.no_ko || '-')}</div>
                    <div class="mb-2"><strong>Nama:</strong> ${escapeHtml(queue.nama_pelanggan || '-')}</div>
                    <div class="mb-3"><strong>Studio:</strong> ${escapeHtml(queue.studio_nama || '-')}</div>
                    ${groupsHtml || '<div class="text-muted">Tidak ada item order untuk KO ini.</div>'}
                `);
            }

            function renderQueueDetailCard(payload) {
                const queue = payload?.queue || {};
                const groups = payload?.groups || [];
                const groupsHtml = groups.map((group) => {
                    const rows = (group.paket_items || []).map((item, index) => `
                        <tr>
                            <td>${index + 1}</td>
                            <td>${escapeHtml(item.nama || '-')}</td>
                            <td>${escapeHtml(item.tracking_nama || '-')}</td>
                            <td class="text-end">${item.total_qty || 0}</td>
                        </tr>
                    `).join('');
                    return `
                        <div class="mb-3">
                            <div class="fw-semibold mb-1">${escapeHtml(group.paket_nama || 'Item Order')} <span class="text-muted fw-normal">(Qty: ${group.order_qty || 0})</span></div>
                            <div class="table-responsive"><table class="table table-sm table-bordered mb-0">
                                <thead><tr><th>#</th><th>Item</th><th>Tracking</th><th class="text-end">Qty</th></tr></thead>
                                <tbody>${rows || '<tr><td colspan="4" class="text-center text-muted">Tidak ada detail item.</td></tr>'}</tbody>
                            </table></div>
                        </div>
                    `;
                }).join('');

                $('#queue_detail_card_body').html(`
                    <div class="row g-2 mb-3">
                        <div class="col-md-3"><span class="text-muted">No. Antrian</span><div class="fw-semibold">${escapeHtml(queue.nomor_antrian || '-')}</div></div>
                        <div class="col-md-3"><span class="text-muted">No KO</span><div class="fw-semibold">${escapeHtml(queue.no_ko || '-')}</div></div>
                        <div class="col-md-3"><span class="text-muted">Pelanggan</span><div class="fw-semibold">${escapeHtml(queue.nama_pelanggan || '-')}</div></div>
                        <div class="col-md-3"><span class="text-muted">Studio</span><div class="fw-semibold">${escapeHtml(queue.studio_nama || '-')}</div></div>
                        <div class="col-md-3"><span class="text-muted">Jumlah Orang Difoto</span><div class="fw-semibold">${escapeHtml(queue.jumlah_orang_difoto || '-')} orang</div></div>
                    </div>
                    ${queue.catatan ? `<div class="alert alert-light border py-2 mb-2"><strong>Catatan:</strong> ${escapeHtml(queue.catatan)}</div>` : ''}
                    ${queue.deskripsi_background ? `<div class="alert alert-info py-2 mb-3"><strong>Deskripsi Background:</strong> ${escapeHtml(queue.deskripsi_background)}</div>` : ''}
                    ${queue.kostum ? `<div class="alert alert-warning py-2 mb-3"><strong>Kostum:</strong> ${escapeHtml(queue.kostum)}</div>` : ''}
                    ${groupsHtml || '<div class="text-muted">Tidak ada detail item order.</div>'}
                `);
                $('#queue_detail_column').removeClass('d-none');
            }

            function loadQueueDetailCard(queueId) {
                $('#queue_detail_column').removeClass('d-none');
                $('#queue_detail_card_body').html('<div class="text-muted">Memuat detail antrian...</div>');
                $.get(`${URL_TRACKING_DETAIL_BASE}/${queueId}/tracking-detail`)
                    .done(renderQueueDetailCard)
                    .fail(() => $('#queue_detail_card_body').html('<div class="text-danger">Gagal memuat detail antrian.</div>'));
            }

            function loadTrackingDetail(queueId, silentError = false) {
                currentTrackingQueueId = queueId;
                $('#modal_tracking_ko_body').html('<div class="text-muted">Memuat detail tracking...</div>');

                $.get(`${URL_TRACKING_DETAIL_BASE}/${queueId}/tracking-detail`)
                    .done((response) => {
                        renderTrackingModal(response);
                    })
                    .fail((xhr) => {
                        const message = xhr.responseJSON?.message || 'Gagal memuat detail tracking.';
                        if (!silentError) {
                            Swal.fire({ icon: 'error', title: 'Gagal', text: message });
                        }
                        $('#modal_tracking_ko_body').html('<div class="text-danger">Gagal memuat detail tracking.</div>');
                    });
            }

            function refreshByFilter(showError = true) {
                $.get(URL_BOARD, { tanggal_antrian: currentTanggal(), studio_id: currentStudioId() })
                    .done((response) => {
                        setBoardData(response.board || [], false);
                        if (response.latest_queue && response.latest_queue.id > lastKnownQueueId) {
                            if (lastKnownQueueId > 0) {
                                notifyNewQueue(response.latest_queue);
                            }
                            lastKnownQueueId = response.latest_queue.id;
                        }
                    })
                    .fail(() => {
                        if (showError) {
                            Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal memuat board antrian.' });
                        }
                    });
            }

            function stopFallbackPolling() {
                if (fallbackPollingId) {
                    clearInterval(fallbackPollingId);
                    fallbackPollingId = null;
                }
            }

            function startFallbackPolling() {
                if (fallbackPollingId) {
                    return;
                }
                fallbackPollingId = setInterval(() => {
                    if (document.hidden) {
                        return;
                    }
                    refreshByFilter(false);
                }, 5000);
            }

            function disconnectStream() {
                if (eventSource) {
                    eventSource.close();
                    eventSource = null;
                }
                isSseConnected = false;
            }

            function connectStream() {
                disconnectStream();

                if (!window.EventSource) {
                    startFallbackPolling();
                    return;
                }

                const query = new URLSearchParams({
                    tanggal_antrian: currentTanggal() || '',
                    studio_id: String(currentStudioId() || 0),
                });
                eventSource = new EventSource(`${URL_STREAM}?${query.toString()}`);

                eventSource.addEventListener('board', (event) => {
                    isSseConnected = true;
                    stopFallbackPolling();
                    try {
                        const payload = JSON.parse(event.data || '{}');
                        setBoardData(payload.board || [], false);
                    } catch (e) {
                        // noop
                    }
                });

                eventSource.addEventListener('new_queue', (event) => {
                    try {
                        const payload = JSON.parse(event.data || '{}');
                        if (payload.id && payload.id > lastKnownQueueId) {
                            lastKnownQueueId = payload.id;
                            notifyNewQueue(payload);
                            const activeStudio = currentStudioId();
                            if (!activeStudio || activeStudio === parseInt(payload.studio_id, 10)) {
                                refreshByFilter(false);
                            }
                        }
                    } catch (e) {
                        // noop
                    }
                });

                eventSource.onerror = () => {
                    if (!isSseConnected) {
                        startFallbackPolling();
                    }
                    // Biarkan EventSource auto-reconnect.
                };
            }

            $('#btn_refresh_board').on('click', function () {
                refreshByFilter(true);
                connectStream();
            });
            $('#btn_source_folder').on('click', () => choosePhotoFolder('source'));
            $('#btn_destination_folder').on('click', () => choosePhotoFolder('destination'));
            $('#filter_studio_id, #filter_tanggal_antrian').on('change', function () {
                const studioText = $('#filter_studio_id option:selected').text() || '-';
                $('#studio_aktif_label').text(studioText);
                refreshByFilter(false);
                connectStream();
            });

            // Stopwatch stabil: update tampilan timer tiap detik tanpa re-render tabel.
            setInterval(() => {
                if (document.hidden) {
                    return;
                }
                updateVisibleTimers();
            }, 1000);
            refreshDigicamStatus();
            restorePhotoFolderState();
            setInterval(() => {
                if (!document.hidden) refreshDigicamStatus();
            }, 3000);

            $('#studio_board').on('click', '.btn-call', function () {
                const id = $(this).data('id');
                postAction(`${URL_CALL}/${id}/call`, (response) => {
                    Swal.fire({ icon: 'success', title: 'Dipanggil', text: response.message || 'Customer dipanggil.' });
                });
            });

            $('#studio_board').on('click', '.btn-detail', function () {
                loadQueueDetailCard($(this).data('id'));
            });

            $('#btn_close_queue_detail').on('click', function () {
                if (lockedDetailQueueId) return;
                $('#queue_detail_column').addClass('d-none');
            });

            $('#studio_board').on('click', '.btn-start', function () {
                const id = $(this).data('id');
                postAction(`${URL_CALL}/${id}/start`, (response) => {
                    lockedDetailQueueId = parseInt(id, 10);
                    $('#btn_close_queue_detail').prop('disabled', true).attr('title', 'Detail terkunci sampai sesi di-End');
                    loadQueueDetailCard(id);
                    Swal.fire({ icon: 'success', title: 'Sesi Dimulai', text: response.message || 'Sesi foto dimulai.' });
                });
            });

            $('#studio_board').on('click', '.btn-end', function () {
                const id = $(this).data('id');
                postAction(`${URL_CALL}/${id}/end`, (response) => {
                    if (lockedDetailQueueId === parseInt(id, 10)) {
                        lockedDetailQueueId = null;
                        $('#btn_close_queue_detail').prop('disabled', false).removeAttr('title');
                        $('#queue_detail_column').addClass('d-none');
                    }
                    Swal.fire({ icon: 'success', title: 'Sesi Selesai', text: response.message || 'Sesi foto selesai.' });
                });
            });

            $('#studio_board').on('click', '.btn-open-tracking', function () {
                const id = $(this).data('id');
                $('#modal_tracking_ko .modal-title').text('Tracking Order Dari Studio');
                loadTrackingDetail(id, false);
                modalTrackingKo.show();
            });

            $('#modal_tracking_ko_body').on('change', '.tracking-check', function () {
                const checkbox = $(this);
                const antrianId = parseInt(checkbox.data('antrian-id') || '0', 10);
                const orderItemId = parseInt(checkbox.data('order-item-id') || '0', 10);
                const produkId = parseInt(checkbox.data('produk-id') || '0', 10);
                const isChecked = checkbox.is(':checked') ? 1 : 0;

                $.ajax({
                    url: `${URL_TRACKING_TOGGLE_BASE}/${antrianId}/tracking-item-check`,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken() },
                    data: {
                        pesanan_penjualan_item_id: orderItemId,
                        produk_id: produkId,
                        is_checked: isChecked,
                    },
                }).done(() => {
                    loadTrackingDetail(antrianId, true);
                }).fail((xhr) => {
                    checkbox.prop('checked', !checkbox.is(':checked'));
                    const message = xhr.responseJSON?.message || 'Gagal update checklist.';
                    Swal.fire({ icon: 'error', title: 'Gagal', text: message });
                });
            });

            setBoardData(boardData, true);
            const activeQueue = (boardData || []).flatMap((studio) => studio.items || []).find((item) => item.start_at && !item.end_at);
            if (activeQueue) {
                lockedDetailQueueId = parseInt(activeQueue.id, 10);
                $('#btn_close_queue_detail').prop('disabled', true).attr('title', 'Detail terkunci sampai sesi di-End');
                loadQueueDetailCard(activeQueue.id);
            }
            connectStream();

            window.addEventListener('beforeunload', () => {
                disconnectStream();
                stopFallbackPolling();
            });
        })();
    </script>
@endpush
