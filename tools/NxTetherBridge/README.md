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
   dipindahkan ke struktur `Tahun/Bulan/Tanggal/No KO Nama Customer (Fotografer - Studio)`
   di dalam folder tujuan yang dipilih. Contohnya `2026/11. NOVEMBER/02-11-2026/`
   lalu folder KO dengan nama customer, fotografer, dan studio.
5. Nama file mengikuti pola `NoKO(Fotografer-Studio).ext`, lalu `001`, `002`, dan
   seterusnya untuk file berikutnya. Contoh: `4231215(Ace1-Studio2).jpg`,
   `4231215(Ace1-Studio2)001.jpg`. Jika nama sudah ada, nomor urut berikutnya dipakai.

Browser meminta akses baca/tulis untuk kedua folder. Foto yang sudah ada saat
folder sumber dipilih tidak dipindahkan. Halaman harus tetap terbuka selama
pemantauan berlangsung.
