<?php

namespace App\Services;

use App\Models\Pelanggan;
use App\Models\PesananPenjualan;
use Illuminate\Support\Facades\DB;

class MemberPointsService
{
    public function sync(PesananPenjualan $order, string $event): void
    {
        $order = PesananPenjualan::query()->lockForUpdate()->findOrFail($order->id);
        $oldMemberId = $order->member_points_member_id ? (int) $order->member_points_member_id : null;
        $oldAwarded = (int) $order->member_points_awarded;

        $member = null;
        if ((string) $order->status_pembayaran === 'PAID' && (float) $order->total > 0 && $order->pelanggan_id) {
            $candidate = Pelanggan::query()->whereKey($order->pelanggan_id)->lockForUpdate()->first();
            if ($candidate && $candidate->is_member
                && ($candidate->membership_status === 'active' || (int) $candidate->id === $oldMemberId)) {
                $member = $candidate;
            }
        }

        $newMemberId = $member ? (int) $member->id : null;
        $unit = max(1, (int) (DB::table('member_point_settings')->where('id', 1)->value('rupiah_per_point') ?? config('member.rupiah_per_point', 10000)));
        $newAwarded = $member ? (int) floor((float) $order->total / $unit) : 0;
        $amountBasis = $member ? (int) floor((float) $order->total) : 0;

        if ($oldMemberId && $oldMemberId !== $newMemberId && $oldAwarded > 0) {
            $oldMember = Pelanggan::query()->whereKey($oldMemberId)->lockForUpdate()->first();
            if ($oldMember) $this->applyDelta($oldMember, $order, -$oldAwarded, 0, $event . '_REVERSE');
            $oldAwarded = 0;
        }

        $delta = $newAwarded - $oldAwarded;
        if ($member && $delta !== 0) {
            $this->applyDelta($member, $order, $delta, $amountBasis, $event);
        }

        $order->update([
            'member_points_awarded' => $newAwarded,
            'member_points_member_id' => $newMemberId,
        ]);
    }

    private function applyDelta(Pelanggan $member, PesananPenjualan $order, int $delta, int $amountBasis, string $event): void
    {
        $balance = max(0, (int) $member->member_points_balance + $delta);
        $member->update(['member_points_balance' => $balance]);
        DB::table('member_point_ledgers')->insert([
            'pelanggan_id' => $member->id,
            'pesanan_penjualan_id' => $order->id,
            'points_delta' => $delta,
            'balance_after' => $balance,
            'amount_basis' => $amountBasis,
            'event' => substr($event, 0, 30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
