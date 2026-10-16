<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pelanggan extends Model
{
    use HasFactory;

    protected $table = 'pelanggan';

    protected $fillable = [
        'member_id',
        'member_code',
        'cabang_id',
        'referral_code',
        'nama',
        'no_hp',
        'phone_number',
        'phone_verified',
        'email',
        'alamat',
        'catatan',
        'date_of_birth',
        'gender',
        'membership_status',
        'is_member',
        'member_points_balance',
    ];

    protected $casts = [
        'phone_verified' => 'boolean',
        'is_member' => 'boolean',
        'member_points_balance' => 'integer',
        'date_of_birth' => 'date',
    ];

    public function referralOrders()
    {
        return $this->hasMany(PesananPenjualan::class, 'referral_member_id');
    }

    public function cabang()
    {
        return $this->belongsTo(Cabang::class, 'cabang_id');
    }

    public function cabangs()
    {
        return $this->belongsToMany(Cabang::class, 'member_cabang', 'pelanggan_id', 'cabang_id')->withTimestamps();
    }
}
