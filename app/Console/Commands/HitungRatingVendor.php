<?php

namespace App\Console\Commands;

use App\Models\Pemasok;
use App\Services\Procurement\VendorPerformaService;
use Illuminate\Console\Command;

class HitungRatingVendor extends Command
{
    protected $signature = 'procurement:rating-vendor';

    protected $description = 'Hitung ulang rating otomatis semua vendor aktif dari data GR (on-time, kesesuaian qty, reject).';

    public function handle(VendorPerformaService $performa): int
    {
        $n = 0;
        Pemasok::query()->where('status', true)->orderBy('id')->each(function (Pemasok $p) use ($performa, &$n) {
            if ($performa->hitung($p) !== null) {
                $n++;
            }
        });
        $this->info("Rating diperbarui untuk {$n} vendor.");

        return self::SUCCESS;
    }
}
