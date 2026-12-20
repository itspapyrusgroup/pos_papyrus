<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Aplikasi eksternal yang boleh membaca data POS lewat /api/v1 (token per aplikasi, baca saja). */
class ApiKlien extends Model
{
    protected $table = 'api_klien';

    protected $fillable = ['nama', 'token_hash', 'cabang_ids', 'aktif', 'kedaluwarsa_pada', 'terakhir_dipakai_pada', 'terakhir_dipakai_ip'];

    protected $casts = [
        'cabang_ids' => 'array',
        'aktif' => 'boolean',
        'kedaluwarsa_pada' => 'datetime',
        'terakhir_dipakai_pada' => 'datetime',
    ];

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{0: self, 1: string} klien dan token asli (hanya dikembalikan sekali). */
    public static function buat(string $nama, ?array $cabangIds = null, $kedaluwarsa = null): array
    {
        $token = 'pp_' . Str::random(48);
        $klien = static::query()->create([
            'nama' => $nama, 'token_hash' => static::hash($token),
            'cabang_ids' => $cabangIds ? array_values(array_map('intval', $cabangIds)) : null,
            'aktif' => true, 'kedaluwarsa_pada' => $kedaluwarsa,
        ]);

        return [$klien, $token];
    }

    public function bolehDipakai(): bool
    {
        return $this->aktif && (!$this->kedaluwarsa_pada || $this->kedaluwarsa_pada->isFuture());
    }

    /** Daftar cabang yang boleh dibaca; null = semua. */
    public function cabangDiizinkan(): ?array
    {
        return empty($this->cabang_ids) ? null : array_map('intval', $this->cabang_ids);
    }
}
