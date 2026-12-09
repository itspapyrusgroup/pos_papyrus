<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;

class NotifikasiController extends Controller
{
    public function index()
    {
        return view('procurement.notifikasi.index', [
            'notifikasi' => auth()->user()->notifications()->paginate(20),
        ]);
    }

    public function baca(string $id)
    {
        $notif = auth()->user()->notifications()->findOrFail($id);
        $notif->markAsRead();

        return redirect($notif->data['url'] ?? route('procurement.home'));
    }

    public function bacaSemua()
    {
        auth()->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
}
