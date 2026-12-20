<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Approval extends Model
{
    public const ANTRI = 'ANTRI';
    public const MENUNGGU = 'MENUNGGU';
    public const DISETUJUI = 'DISETUJUI';
    public const DITOLAK = 'DITOLAK';
    public const REVISI = 'REVISI';
    public const DIBATALKAN = 'DIBATALKAN';

    protected $table = 'approval';

    protected $fillable = [
        'dokumen_type', 'dokumen_id', 'siklus', 'level', 'aturan_approval_id', 'role_id',
        'approver_user_id', 'approver_id', 'status', 'komentar', 'acted_at',
    ];

    protected $casts = ['acted_at' => 'datetime'];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function penugasan()
    {
        return $this->belongsTo(User::class, 'approver_user_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function labelTugas(): string
    {
        return $this->penugasan?->name ?? $this->role?->nama ?? '-';
    }
}
