<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AturanApproval extends Model
{
    protected $table = 'aturan_approval';

    protected $fillable = [
        'perusahaan_id', 'kategori_budget_id', 'level', 'min_nominal', 'max_nominal',
        'role_id', 'user_id', 'status',
    ];

    protected $casts = [
        'status' => 'boolean',
        'level' => 'integer',
        'min_nominal' => 'decimal:2',
        'max_nominal' => 'decimal:2',
    ];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function perusahaan()
    {
        return $this->belongsTo(Perusahaan::class);
    }

    public function kategoriBudget()
    {
        return $this->belongsTo(KategoriBudget::class);
    }

    public function labelApprover(): string
    {
        return $this->user?->name ?? $this->role?->nama ?? '-';
    }

    /** Makin spesifik makin besar: dipakai memilih aturan bila ada beberapa untuk level yang sama. */
    public function spesifisitas(): int
    {
        return ($this->perusahaan_id ? 2 : 0) + ($this->kategori_budget_id ? 1 : 0);
    }
}
