<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Faktur/Pembayaran/Retur pindah ke modul Purchasing: kolom pembatalan (void), no. faktur supplier, tautan GR, dan izin baru. */
return new class extends Migration {
    private array $izin = [
        ['procurement.tagihan.read', 'procurement.tagihan', 'read', 'Lihat Tagihan Supplier & Hutang'],
        ['procurement.tagihan.manage', 'procurement.tagihan', 'create', 'Input Faktur, Pembayaran & Pembatalan Tagihan Supplier'],
        ['procurement.retur.read', 'procurement.retur', 'read', 'Lihat Retur Pembelian'],
        ['procurement.retur.manage', 'procurement.retur', 'create', 'Buat & Batalkan Retur Pembelian'],
    ];

    public function up(): void
    {
        Schema::table('faktur_pembelian', function (Blueprint $t) {
            $t->string('nomor_faktur_supplier', 60)->nullable()->after('nomor_faktur');
            $t->text('alasan_selisih')->nullable();
            $t->timestamp('dibatalkan_at')->nullable();
            $t->unsignedBigInteger('dibatalkan_oleh')->nullable();
            $t->string('alasan_batal', 500)->nullable();
            $t->index('jatuh_tempo');
        });
        Schema::table('pembayaran_pembelian', function (Blueprint $t) {
            $t->string('referensi', 80)->nullable()->after('nominal');
            $t->timestamp('dibatalkan_at')->nullable();
            $t->unsignedBigInteger('dibatalkan_oleh')->nullable();
            $t->string('alasan_batal', 500)->nullable();
        });
        Schema::table('retur_pembelian', function (Blueprint $t) {
            $t->timestamp('dibatalkan_at')->nullable();
            $t->unsignedBigInteger('dibatalkan_oleh')->nullable();
            $t->string('alasan_batal', 500)->nullable();
        });

        foreach ($this->izin as [$kode, $modul, $aksi, $label]) {
            DB::table('permissions')->updateOrInsert(['kode' => $kode], ['modul' => $modul, 'aksi' => $aksi, 'label' => $label, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Role yang selama ini boleh memakai menu Pembelian lama otomatis mewarisi izin di Purchasing.
        $peta = ['pembelian.faktur.read' => 'procurement.tagihan.read', 'pembelian.pembayaran.read' => 'procurement.tagihan.read',
            'pembelian.faktur.create' => 'procurement.tagihan.manage', 'pembelian.pembayaran.create' => 'procurement.tagihan.manage',
            'pembelian.retur.read' => 'procurement.retur.read', 'pembelian.retur.create' => 'procurement.retur.manage'];
        $id = fn (string $k) => DB::table('permissions')->where('kode', $k)->value('id');
        $akses = $id('procurement.access');
        foreach ($peta as $lama => $baru) {
            if (!$id($lama) || !$id($baru)) {
                continue;
            }
            foreach (DB::table('permission_role')->where('permission_id', $id($lama))->pluck('role_id') as $roleId) {
                foreach (array_filter([$baru, 'procurement.access']) as $kode) {
                    DB::table('permission_role')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $id($kode)], ['created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->izin as [$kode]) {
            $id = DB::table('permissions')->where('kode', $kode)->value('id');
            if ($id) {
                DB::table('permission_role')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }
        Schema::table('retur_pembelian', fn (Blueprint $t) => $t->dropColumn(['dibatalkan_at', 'dibatalkan_oleh', 'alasan_batal']));
        Schema::table('pembayaran_pembelian', fn (Blueprint $t) => $t->dropColumn(['referensi', 'dibatalkan_at', 'dibatalkan_oleh', 'alasan_batal']));
        Schema::table('faktur_pembelian', function (Blueprint $t) {
            $t->dropIndex(['jatuh_tempo']);
            $t->dropColumn(['nomor_faktur_supplier', 'alasan_selisih', 'dibatalkan_at', 'dibatalkan_oleh', 'alasan_batal']);
        });
    }
};
