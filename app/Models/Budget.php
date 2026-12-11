<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Budget extends Model
{
    protected $table = 'budget';

    protected $fillable = ['periode', 'perusahaan_id', 'kategori_budget_id', 'cabang_id', 'nominal', 'catatan', 'dibuat_oleh'];

    protected $casts = ['nominal' => 'decimal:2'];

    public function perusahaan(): BelongsTo { return $this->belongsTo(Perusahaan::class); }

    public function kategori(): BelongsTo { return $this->belongsTo(KategoriBudget::class, 'kategori_budget_id'); }

    public function cabang(): BelongsTo { return $this->belongsTo(Cabang::class); }
}
