<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Jejak audit generik. Kolom entitas/entitas_id berasal dari tabel audit_log awal.
 */
class AuditLog extends Model
{
    protected $table = 'audit_log';

    protected $fillable = [
        'user_id', 'role_nama', 'entitas', 'entitas_id', 'aksi', 'komentar', 'data_lama', 'data_baru', 'ip',
    ];

    protected $casts = [
        'data_lama' => 'array',
        'data_baru' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function catat(
        Model $dokumen,
        string $aksi,
        ?array $lama = null,
        ?array $baru = null,
        ?string $komentar = null,
        ?User $user = null,
    ): self {
        $user ??= auth()->user();

        return static::query()->create([
            'user_id' => $user?->id,
            'role_nama' => $user?->role?->nama,
            'entitas' => $dokumen->getTable(),
            'entitas_id' => $dokumen->getKey(),
            'aksi' => $aksi,
            'komentar' => $komentar,
            'data_lama' => $lama,
            'data_baru' => $baru,
            'ip' => request()?->ip(),
        ]);
    }
}
