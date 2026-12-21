<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportPoCsvCommand extends Command
{
    protected $signature = 'procurement:import-po-csv {file : Path absolut ke file CSV}';
    protected $description = 'Import data PO dari CSV ke tabel pemasok, produk, dan harga_supplier_history';

    // Supplier yang dikenal sebagai marketplace/toko online
    private array $marketplace = ['SHOPEE', 'SHOPPE', 'SHOOPE', 'TOKOPEDIA', 'ONLINE', 'LAZADA'];

    public function handle(): int
    {
        $path = $this->argument('file');

        if (! file_exists($path)) {
            $this->error("File tidak ditemukan: {$path}");
            return 1;
        }

        $rows = $this->parseCsv($path);
        $this->info('Total baris CSV: ' . count($rows));

        DB::transaction(function () use ($rows) {
            $pemasokMap = $this->upsertPemasok($rows);
            $produkMap  = $this->upsertProduk($rows);
            $this->insertHargaHistory($rows, $pemasokMap, $produkMap);
        });

        $this->info('Import selesai.');
        return 0;
    }

    // ── CSV Parser ────────────────────────────────────────────────────────────

    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $rows   = [];

        while (($line = fgetcsv($handle)) !== false) {
            if (count($line) < count($header)) {
                $line = array_pad($line, count($header), null);
            }
            $rows[] = array_combine($header, $line);
        }

        fclose($handle);
        return $rows;
    }

    // ── Pemasok ───────────────────────────────────────────────────────────────

    private function upsertPemasok(array $rows): array
    {
        $namaList = collect($rows)
            ->pluck('nama_supplier')
            ->map(fn($n) => trim(strtoupper($n)))
            ->filter()
            ->unique()
            ->values();

        $this->info("Supplier unik: {$namaList->count()}");

        // Ambil kode terakhir untuk auto-increment
        $lastKode = DB::table('pemasok')
            ->where('kode', 'like', 'SUP%')
            ->orderByRaw("CAST(SUBSTRING(kode, 4) AS UNSIGNED) DESC")
            ->value('kode');

        $counter = $lastKode ? ((int) substr($lastKode, 3)) + 1 : 1;

        $map = []; // nama_upper => pemasok_id

        // Preload existing
        DB::table('pemasok')->get(['id', 'nama'])->each(function ($p) use (&$map) {
            $map[strtoupper(trim($p->nama))] = $p->id;
        });

        $bar = $this->output->createProgressBar($namaList->count());
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% -- %message%');

        foreach ($namaList as $nama) {
            $bar->setMessage($nama);
            $bar->advance();

            if (isset($map[$nama])) {
                continue; // sudah ada
            }

            $tipe = in_array($nama, $this->marketplace) ? 'MARKETPLACE' : 'SUPPLIER';
            $kode = 'SUP' . str_pad($counter++, 4, '0', STR_PAD_LEFT);

            $id = DB::table('pemasok')->insertGetId([
                'kode'              => $kode,
                'nama'              => $nama,
                'tipe'              => $tipe,
                'kategori'          => 'Default',
                'credit_terms_hari' => 0,
                'status'            => true,
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);

            $map[$nama] = $id;
        }

        $bar->finish();
        $this->newLine();
        $this->info("Pemasok diproses: {$namaList->count()}");

        return $map;
    }

    // ── Produk ────────────────────────────────────────────────────────────────

    private function upsertProduk(array $rows): array
    {
        // Key: "NAMA_BARANG|SATUAN" → produk_id
        $itemList = collect($rows)
            ->map(fn($r) => [
                'nama'   => trim(strtoupper($r['nama_barang'] ?? '')),
                'satuan' => trim(strtoupper($r['satuan'] ?? '')),
            ])
            ->filter(fn($i) => $i['nama'] !== '')
            ->unique(fn($i) => $i['nama'] . '|' . $i['satuan'])
            ->values();

        $this->info("Produk unik: {$itemList->count()}");

        // Preload existing by nama (case-insensitive match)
        $map = [];
        DB::table('produk')->get(['id', 'nama', 'satuan'])->each(function ($p) use (&$map) {
            $key = strtoupper(trim($p->nama)) . '|' . strtoupper(trim($p->satuan ?? ''));
            $map[$key] = $p->id;
            // juga map tanpa satuan sebagai fallback
            $map[strtoupper(trim($p->nama)) . '|'] = $p->id;
        });

        // Kode terakhir
        $lastKode = DB::table('produk')
            ->where('kode', 'like', 'PRD%')
            ->orderByRaw("CAST(SUBSTRING(kode, 4) AS UNSIGNED) DESC")
            ->value('kode');

        $counter = $lastKode ? ((int) substr($lastKode, 3)) + 1 : 1;

        // Ambil kategori_produk_id untuk SUPPLIES dan BAHAN BAKU
        $kategoriMap = DB::table('kategori_produk')
            ->whereIn('nama', ['SUPPLIES', 'BAHAN BAKU', 'Supplies', 'Bahan Baku'])
            ->get(['id', 'nama'])
            ->mapWithKeys(fn($k) => [strtoupper($k->nama) => $k->id])
            ->toArray();

        $bar = $this->output->createProgressBar($itemList->count());
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% -- %message%');

        foreach ($itemList as $item) {
            $key = $item['nama'] . '|' . $item['satuan'];
            $bar->setMessage($item['nama']);
            $bar->advance();

            if (isset($map[$key])) {
                continue;
            }

            // Cari kategori dari CSV (ambil dari baris pertama yang cocok)
            $csvRow = collect($rows)->first(
                fn($r) => strtoupper(trim($r['nama_barang'] ?? '')) === $item['nama']
            );
            $kategoriNama = strtoupper(trim($csvRow['kategori'] ?? ''));
            $kategoriId   = $kategoriMap[$kategoriNama] ?? null;

            $kode = 'PRD' . str_pad($counter++, 5, '0', STR_PAD_LEFT);

            $id = DB::table('produk')->insertGetId([
                'kode'               => $kode,
                'nama'               => $item['nama'],
                'tipe'               => 'BARANG',
                'kategori_produk_id' => $kategoriId,
                'track_stok'         => false,
                'harga_default'      => 0,
                'satuan'             => $item['satuan'] ?: null,
                'status'             => true,
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);

            $map[$key] = $id;
        }

        $bar->finish();
        $this->newLine();
        $this->info("Produk diproses: {$itemList->count()}");

        return $map;
    }

    // ── Harga History ─────────────────────────────────────────────────────────

    private function insertHargaHistory(array $rows, array $pemasokMap, array $produkMap): void
    {
        $inserted = 0;
        $skipped  = 0;

        foreach ($rows as $row) {
            $harga = (float) ($row['harga_satuan'] ?? 0);
            if ($harga <= 0) {
                $skipped++;
                continue;
            }

            $namaSup = strtoupper(trim($row['nama_supplier'] ?? ''));
            $namaPrd = strtoupper(trim($row['nama_barang'] ?? ''));
            $satuan  = strtoupper(trim($row['satuan'] ?? ''));

            $pemasokId = $pemasokMap[$namaSup] ?? null;
            $produkId  = $produkMap[$namaPrd . '|' . $satuan]
                      ?? $produkMap[$namaPrd . '|']
                      ?? null;

            if (! $pemasokId || ! $produkId) {
                $skipped++;
                continue;
            }

            // Tanggal: pakai tgl_po jika ada, fallback tgl_pengajuan
            $tgl = $row['tgl_po'] ?: $row['tgl_pengajuan'] ?: null;
            if (! $tgl) {
                $skipped++;
                continue;
            }

            // Cek duplikat: pemasok + produk + tanggal + nomor_po
            $noPo = $row['no_po'] ?: null;
            $exists = DB::table('harga_supplier_history')
                ->where('pemasok_id', $pemasokId)
                ->where('produk_id', $produkId)
                ->where('tanggal', $tgl)
                ->where('nomor_po', $noPo)
                ->where('sumber', 'IMPORT')
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            DB::table('harga_supplier_history')->insert([
                'pemasok_id'          => $pemasokId,
                'produk_id'           => $produkId,
                'perusahaan_id'       => null,
                'pesanan_pembelian_id' => null,
                'tanggal'             => $tgl,
                'qty'                 => (float) ($row['qty'] ?? 0),
                'satuan'              => $satuan ?: null,
                'harga'               => $harga,
                'nomor_po'            => $noPo,
                'sumber'              => 'IMPORT',
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);

            $inserted++;
        }

        $this->info("Harga history: {$inserted} inserted, {$skipped} skipped");
    }
}
