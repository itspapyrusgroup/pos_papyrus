<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PermintaanBarang;
use App\Services\Procurement\ApprovalService;

class HomeController extends Controller
{
    public function index(ApprovalService $approval)
    {
        $user = auth()->user();
        $saya = PermintaanBarang::query()->where('dibuat_oleh', $user->id);

        return view('procurement.home', [
            'inbox' => $user->hasPermission('procurement.approval.approve') ? $approval->inbox($user)->take(5) : collect(),
            'perluRevisi' => (clone $saya)->where('status', PermintaanBarang::STATUS_REVISI)->latest('id')->get(),
            'draft' => (clone $saya)->where('status', PermintaanBarang::STATUS_DRAFT)->latest('id')->limit(5)->get(),
            'menunggu' => (clone $saya)->where('status', 'like', PermintaanBarang::STATUS_MENUNGGU_PREFIX . '%')->latest('id')->limit(5)->get(),
        ]);
    }
}
