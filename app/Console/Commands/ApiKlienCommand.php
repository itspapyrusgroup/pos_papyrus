<?php

namespace App\Console\Commands;

use App\Models\ApiKlien;
use Illuminate\Console\Command;

class ApiKlienCommand extends Command
{
    protected $signature = 'api:klien {aksi : buat|daftar|cabut|aktifkan} {nama_atau_id? : Nama (buat) atau ID klien} {--cabang=* : ID cabang yang boleh dibaca (kosong = semua)} {--hari= : Masa berlaku token dalam hari}';

    protected $description = 'Kelola token API baca-saja untuk aplikasi eksternal (/api/v1).';

    public function handle(): int
    {
        $arg = $this->argument('nama_atau_id');

        switch ($this->argument('aksi')) {
            case 'buat':
                if (!$arg) {
                    $this->error('Beri nama aplikasi: php artisan api:klien buat "Nama Aplikasi" --cabang=1 --cabang=2');
                    return self::FAILURE;
                }
                [$klien, $token] = ApiKlien::buat($arg, $this->option('cabang') ?: null, $this->option('hari') ? now()->addDays((int) $this->option('hari')) : null);
                $this->info("Klien #{$klien->id} '{$klien->nama}' dibuat. Cabang: " . ($klien->cabangDiizinkan() ? implode(',', $klien->cabangDiizinkan()) : 'semua'));
                $this->line('Token (simpan sekarang, tidak akan ditampilkan lagi):');
                $this->line($token);
                return self::SUCCESS;

            case 'daftar':
                $this->table(['ID', 'Nama', 'Cabang', 'Aktif', 'Kedaluwarsa', 'Terakhir dipakai'], ApiKlien::query()->orderBy('id')->get()->map(fn ($k) => [
                    $k->id, $k->nama, $k->cabangDiizinkan() ? implode(',', $k->cabangDiizinkan()) : 'semua', $k->aktif ? 'ya' : 'tidak',
                    $k->kedaluwarsa_pada?->format('d/m/Y') ?? '-', $k->terakhir_dipakai_pada?->format('d/m/Y H:i') ?? '-',
                ])->all());
                return self::SUCCESS;

            case 'cabut':
            case 'aktifkan':
                $klien = ApiKlien::query()->find((int) $arg);
                if (!$klien) {
                    $this->error('Klien tidak ditemukan.');
                    return self::FAILURE;
                }
                $klien->update(['aktif' => $this->argument('aksi') === 'aktifkan']);
                $this->info("Klien #{$klien->id} " . ($klien->aktif ? 'diaktifkan.' : 'dicabut.'));
                return self::SUCCESS;
        }

        $this->error('Aksi tidak dikenal. Gunakan: buat, daftar, cabut, aktifkan.');

        return self::FAILURE;
    }
}
