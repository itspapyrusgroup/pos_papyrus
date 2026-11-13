# NX Tether Bridge

Bridge Windows lokal yang melaporkan apakah proses NX Tether berjalan. Halaman
Antrian Studio memakai status ini sebelum membaca/memindahkan foto dari folder
yang dipilih melalui Chrome atau Edge.

## Menjalankan

Jalankan `out/NxTetherBridge.exe` dan biarkan jendela tetap terbuka. Bridge
mendengarkan hanya pada `127.0.0.1:18765`; cek status tersedia di `/status`.
Build ini memerlukan .NET 10 Desktop Runtime pada komputer studio. Distribusikan
seluruh isi folder `out`, bukan hanya file `.exe`.

## Alur di halaman Studio

1. Jalankan bridge.
2. Buka halaman Antrian Studio menggunakan Chrome atau Edge.
3. Pilih folder tujuan NX Tether sebagai sumber dan folder keluaran sebagai tujuan.
4. Mulai sesi foto. Saat NX Tether terdeteksi, foto baru yang selesai ditulis
   dipindahkan ke subfolder sesuai KO sesi aktif.

Browser meminta akses baca/tulis untuk kedua folder. Foto yang sudah ada saat
folder sumber dipilih tidak dipindahkan. Halaman harus tetap terbuka selama
pemantauan berlangsung.
