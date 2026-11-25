<?php

namespace App\Http\Controllers;

use App\Models\AntrianStudio;
use App\Models\KantongOrder;
use App\Models\User;
use App\Services\XlsxExportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class LaporanDurasiFotograferController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'cabang_id' => ['nullable', 'exists:cabang,id'],
            'fotografer_id' => ['nullable', 'integer'],
        ]);

        $dateFrom = $validated['date_from'] ?? now()->startOfMonth()->toDateString();
        $dateTo = $validated['date_to'] ?? now()->toDateString();
        if (Carbon::parse($dateFrom)->gt(Carbon::parse($dateTo))) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $cabangId = $this->resolveCabangFilter($request);
        $this->ensureCabangAccessible($cabangId);
        $fotograferId = !empty($validated['fotografer_id']) ? (int) $validated['fotografer_id'] : null;

        // Hanya sesi yang sudah selesai (start_at & end_at terisi) yang dihitung.
        $baseQuery = AntrianStudio::query()
            ->whereNotNull('start_at')
            ->whereNotNull('end_at')
            ->whereNotNull('photographer_user_id')
            ->whereHas('bookingStudio', function ($q) use ($dateFrom, $dateTo) {
                $q->whereDate('tanggal_booking', '>=', $dateFrom)
                    ->whereDate('tanggal_booking', '<=', $dateTo);
            });
        $this->applyCabangScope($baseQuery);
        if ($cabangId) {
            $baseQuery->where('cabang_id', $cabangId);
        }

        $fotograferList = User::query()
            ->whereIn('id', (clone $baseQuery)->select('photographer_user_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($fotograferId) {
            $baseQuery->where('photographer_user_id', $fotograferId);
        }

        $sessions = $baseQuery
            ->with([
                'photographer:id,name',
                'studio:id,nama',
                'bookingStudio:id,pesanan_penjualan_id,tanggal_booking',
                'bookingStudio.pesananPenjualan:id,customer_name,pelanggan_id',
                'bookingStudio.pesananPenjualan.pelanggan:id,nama',
                'bookingStudio.pesananPenjualan.kantongOrder:id,pesanan_penjualan_id,nomor_ko',
            ])
            ->orderBy('start_at')
            ->get();

        // Fotografer -> KO, durasi dijumlahkan bila satu KO punya lebih dari satu sesi.
        $groups = [];
        foreach ($sessions as $s) {
            $order = $s->bookingStudio?->pesananPenjualan;
            $noKo = $order?->kantongOrder?->nomor_ko
                ?? ($order?->id ? KantongOrder::where('pesanan_penjualan_id', $order->id)->value('nomor_ko') : null)
                ?? '-';
            $seconds = max(0, (int) $s->start_at->diffInSeconds($s->end_at));
            $uid = (int) $s->photographer_user_id;

            $groups[$uid]['nama'] ??= $s->photographer?->name ?? "User #{$uid}";
            $key = $noKo === '-' ? 'antrian-' . $s->id : $noKo;
            $row = &$groups[$uid]['ko'][$key];
            $row ??= [
                'no_ko' => $noKo,
                'customer' => $order?->pelanggan?->nama ?? $order?->customer_name ?? '-',
                'tanggal' => optional($s->bookingStudio?->tanggal_booking)->format('Y-m-d'),
                'studios' => [],
                'sesi' => 0,
                'detik' => 0,
            ];
            $row['sesi']++;
            $row['detik'] += $seconds;
            if ($s->studio?->nama) {
                $row['studios'][$s->studio->nama] = true;
            }
            unset($row);
        }

        $report = collect($groups)->map(function ($g) {
            $ko = collect($g['ko'])->map(function ($k) {
                $k['studio'] = implode(', ', array_keys($k['studios']));
                return $k;
            })->sortBy('tanggal')->values();
            $total = (int) $ko->sum('detik');

            return [
                'nama' => $g['nama'],
                'jumlah_ko' => $ko->count(),
                'jumlah_sesi' => (int) $ko->sum('sesi'),
                'total_detik' => $total,
                'rata_detik' => $ko->count() ? (int) round($total / $ko->count()) : 0,
                'min_detik' => (int) $ko->min('detik'),
                'max_detik' => (int) $ko->max('detik'),
                'ko' => $ko,
            ];
        })->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $mode = $request->input('export_xlsx');
        if ($mode) {
            return $this->export($report, $mode, $dateFrom, $dateTo);
        }

        return view('pages.pos.laporan-durasi-fotografer', [
            'cabangs' => $this->accessibleCabangQuery()->get(['id', 'nama']),
            'fotograferList' => $fotograferList,
            'report' => $report,
            'summary' => [
                'fotografer' => $report->count(),
                'ko' => (int) $report->sum('jumlah_ko'),
                'total_detik' => (int) $report->sum('total_detik'),
            ],
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'cabang_id' => $cabangId,
                'fotografer_id' => $fotograferId,
            ],
        ]);
    }

    private function export($report, string $mode, string $dateFrom, string $dateTo)
    {
        $fmt = fn (int $s) => sprintf('%02d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60);
        $menit = fn (int $s) => round($s / 60, 2);

        if ($mode === 'rekap') {
            $headers = ['Fotografer', 'Jumlah KO', 'Jumlah Sesi', 'Total Durasi', 'Total Menit', 'Rata-rata per KO', 'Tercepat', 'Terlama'];
            $rows = $report->map(fn ($g) => [
                $g['nama'], $g['jumlah_ko'], $g['jumlah_sesi'], $fmt($g['total_detik']), $menit($g['total_detik']),
                $fmt($g['rata_detik']), $fmt($g['min_detik']), $fmt($g['max_detik']),
            ])->all();
            $title = 'Rekap Fotografer';
        } else {
            $headers = ['Fotografer', 'Tanggal', 'No KO', 'Nama Customer', 'Studio', 'Jumlah Sesi', 'Durasi', 'Durasi (Menit)'];
            $rows = [];
            foreach ($report as $g) {
                foreach ($g['ko'] as $k) {
                    $rows[] = [$g['nama'], $k['tanggal'], $k['no_ko'], $k['customer'], $k['studio'], $k['sesi'], $fmt($k['detik']), $menit($k['detik'])];
                }
            }
            $title = 'Durasi per KO';
        }

        return app(XlsxExportService::class)->download(
            "laporan-durasi-fotografer-{$mode}-{$dateFrom}_{$dateTo}.xlsx",
            $headers,
            $rows,
            $title
        );
    }
}
