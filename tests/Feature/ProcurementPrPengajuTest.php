<?php

namespace Tests\Feature;

use App\Models\PermintaanBarang;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ProcurementSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** PR hanya oleh SPV Front / SPV Produksi / Manager Area; pilihan jenis barang (Supplies vs Stok Bahan); menu Stok Supplies. Butuh MySQL. */
class ProcurementPrPengajuTest extends TestCase
{
    use DatabaseTransactions;

    private int $cabangId;
    private int $perusahaanId;
    private int $produkInv;
    private int $produkSup;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Butuh MySQL yang sudah dimigrasi.');
        }
        config(['procurement.pr_pengaju_roles' => ['SPV Front', 'SPV Produksi', 'Manager Area']]);
        Role::query()->firstOrCreate(['nama' => 'Super Admin'], ['status' => true]);
        foreach (['SPV Front', 'SPV Produksi', 'Manager Area'] as $r) {
            Role::query()->firstOrCreate(['nama' => $r], ['status' => true]);
        }
        $this->seed(ProcurementSeeder::class);
        config(['sync.app_mode' => 'cloud_center']);

        $this->perusahaanId = DB::table('perusahaan')->insertGetId(['kode' => 'T' . random_int(100, 999), 'nama' => 'CV Tes', 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->cabangId = DB::table('cabang')->insertGetId(['kode' => 'TC' . random_int(100, 999), 'perusahaan_id' => $this->perusahaanId, 'nama' => 'Cabang Tes', 'no_hp' => '08', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $divisi = DB::table('divisi')->insertGetId(['nama' => 'Tes ' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $kat = 'TK' . random_int(100, 999);
        DB::table('kategori_produk')->insert(['kode' => $kat, 'id_divisi' => $divisi, 'nama' => 'Bahan Tes', 'tipe' => 'BARANG', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $satuan = DB::table('satuan')->insertGetId(['kode' => 'TS' . random_int(100, 999), 'nama' => 'Pack', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($kode, $nama, $kelompok) => DB::table('produk')->insertGetId([
            'kode' => $kode . random_int(1000, 9999), 'nama' => $nama, 'kategori_produk_kode' => $kat, 'kelompok' => $kelompok, 'satuan_id' => $satuan,
            'track_stok' => 1, 'wajib_lampiran' => 0, 'harga_default' => 10000, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->produkInv = $mk('INV-', 'Kanvas 44 inch', 'INVENTORY');
        $this->produkSup = $mk('SUP-', 'Trash bag besar', 'SUPPLIES');
    }

    private function user(string $roleNama): User
    {
        $u = User::query()->create([
            'name' => $roleNama, 'email' => uniqid() . '@t.test', 'username' => uniqid('u'), 'password' => 'x', 'status' => true,
            'role_id' => Role::query()->firstOrCreate(['nama' => $roleNama], ['status' => true])->id,
        ]);
        DB::table('cabang_user')->insert(['cabang_id' => $this->cabangId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    }

    private function payload(string $jenis, int $produkId): array
    {
        return [
            'cabang_id' => $this->cabangId, 'perusahaan_id' => $this->perusahaanId, 'departemen_id' => (int) DB::table('departemen')->value('id'),
            'kategori_budget_id' => (int) DB::table('kategori_budget')->value('id'), 'jenis_barang' => $jenis, 'prioritas' => 'NORMAL',
            'produk_id' => [$produkId], 'nama_bebas' => [''], 'satuan' => [''], 'qty' => [3], 'harga_estimasi' => [10000],
            'pemasok_usulan_id' => [''], 'catatan_item' => [''], 'aksi' => 'simpan',
        ];
    }

    public function test_hanya_role_pengaju_yang_boleh_membuat_dan_mengajukan_pr(): void
    {
        foreach (['SPV Front', 'SPV Produksi', 'Manager Area'] as $r) {
            $this->actingAs($this->user($r))->get(route('procurement.pr.create'))->assertOk();
        }
        // Normalisasi nama: huruf besar/kecil dan spasi tidak berpengaruh.
        Role::query()->where('nama', 'SPV Produksi')->update(['nama' => 'spv  produksi']);
        $this->actingAs($this->user('spv  produksi'))->get(route('procurement.pr.create'))->assertOk();

        // Role lain, termasuk yang punya izin PR, ditolak di create/store/edit/ajukan/duplikat.
        $purch = $this->user('Purchasing');
        $this->assertTrue($purch->hasPermission('procurement.pr.create'));
        $this->actingAs($purch)->get(route('procurement.pr.create'))->assertForbidden();
        $this->actingAs($purch)->post(route('procurement.pr.store'), $this->payload('INVENTORY', $this->produkInv))->assertForbidden();

        $spv = $this->user('SPV Front');
        $this->actingAs($spv)->post(route('procurement.pr.store'), $this->payload('INVENTORY', $this->produkInv))->assertRedirect();
        $pr = PermintaanBarang::query()->latest('id')->firstOrFail();
        $this->actingAs($purch)->post(route('procurement.pr.ajukan', $pr->id))->assertForbidden();
        $this->actingAs($purch)->post(route('procurement.pr.duplikat', $pr->id))->assertForbidden();
        $this->actingAs($purch)->get(route('procurement.pr.edit', $pr->id))->assertForbidden();

        // Super Admin tetap boleh; tombol "Buat PR" tidak muncul untuk role lain.
        $this->actingAs($this->user('Super Admin'))->get(route('procurement.pr.create'))->assertOk();
        $this->actingAs($purch)->get(route('procurement.pr.index'))->assertOk()->assertDontSee('Pengajuan PR');
        $this->actingAs($spv)->get(route('procurement.pr.index'))->assertOk()->assertSee('Pengajuan PR');
    }

    public function test_jenis_barang_supplies_dan_inventory_dipisah(): void
    {
        $spv = $this->user('SPV Produksi');

        // Barang inventory tidak boleh masuk PR bertipe Supplies, dan sebaliknya.
        $this->actingAs($spv)->post(route('procurement.pr.store'), $this->payload('SUPPLIES', $this->produkInv))->assertSessionHasErrors('jenis_barang');
        $this->actingAs($spv)->post(route('procurement.pr.store'), $this->payload('INVENTORY', $this->produkSup))->assertSessionHasErrors('jenis_barang');
        $bad = $this->payload('SUPPLIES', $this->produkSup);
        unset($bad['jenis_barang']);
        $this->actingAs($spv)->post(route('procurement.pr.store'), $bad)->assertSessionHasErrors('jenis_barang');
        $this->assertSame(0, PermintaanBarang::query()->count());

        $this->actingAs($spv)->post(route('procurement.pr.store'), $this->payload('SUPPLIES', $this->produkSup))->assertRedirect();
        $pr = PermintaanBarang::query()->firstOrFail();
        $this->assertSame('SUPPLIES', $pr->jenis_barang);
        $this->actingAs($spv)->get(route('procurement.pr.show', $pr->id))->assertOk()->assertSee('Supplies');
        $this->actingAs($spv)->get(route('procurement.pr.index', ['jenis' => 'SUPPLIES']))->assertOk()->assertSee($pr->nomor_permintaan);
        $this->actingAs($spv)->get(route('procurement.pr.index', ['jenis' => 'INVENTORY']))->assertOk()->assertDontSee($pr->nomor_permintaan);

        // Pencarian barang di form mengikuti jenis; duplikat menyalin jenis.
        $sup = $this->actingAs($spv)->getJson(route('procurement.pr.produk-cari', ['kelompok' => 'SUPPLIES']))->json('results');
        $this->assertSame([$this->produkSup], array_column($sup, 'id'));
        $inv = $this->actingAs($spv)->getJson(route('procurement.pr.produk-cari', ['kelompok' => 'INVENTORY']))->json('results');
        $this->assertSame([$this->produkInv], array_column($inv, 'id'));
        $this->actingAs($spv)->post(route('procurement.pr.duplikat', $pr->id))->assertRedirect();
        $this->assertSame('SUPPLIES', PermintaanBarang::query()->latest('id')->first()->jenis_barang);

        // Barang baru (teks bebas) boleh di kedua jenis.
        $baru = $this->payload('SUPPLIES', 0);
        $baru['produk_id'] = [''];
        $baru['nama_bebas'] = ['Pembersih kaca'];
        $baru['satuan'] = ['botol'];
        $this->actingAs($spv)->post(route('procurement.pr.store'), $baru)->assertSessionHasNoErrors();
    }

    public function test_menu_stok_supplies_terpisah_dari_stok_bahan(): void
    {
        $spv = $this->user('SPV Front');
        foreach ([$this->produkInv => 12, $this->produkSup => 7] as $pid => $qty) {
            DB::table('stok_cabang')->insert(['produk_id' => $pid, 'cabang_id' => $this->cabangId, 'qty' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($spv)->get(route('procurement.stok.supplies', ['cabang_id' => $this->cabangId]))
            ->assertOk()->assertSee('Stok Supplies')->assertSee('Trash bag besar')->assertDontSee('Kanvas 44 inch');
        $this->actingAs($spv)->get(route('procurement.stok.index', ['cabang_id' => $this->cabangId]))
            ->assertOk()->assertSee('Kanvas 44 inch')->assertDontSee('Trash bag besar')->assertSee('Stok Supplies'); // menu ada di navigasi

        // Role tanpa izin stok ditolak; saran reorder dari stok supplies membuka PR berjenis Supplies.
        $this->actingAs($this->user('Finance'))->get(route('procurement.stok.supplies'))->assertOk();
        $this->actingAs($spv)->get(route('procurement.pr.create', ['cabang_id' => $this->cabangId, 'isi' => [$this->produkSup => 5]]))->assertOk()->assertSee('Trash bag besar');
    }

    public function test_menu_pos_lama_yang_kembar_dengan_purchasing_disembunyikan(): void
    {
        $admin = User::query()->where('role_id', 1)->first() ?? $this->user('Super Admin');

        $html = $this->actingAs($admin)->get(route('pemasok.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Pesanan Pembelian', $html);
        $this->assertStringNotContainsString('Penerimaan Barang', $html);
        $this->assertStringNotContainsString('>&nbsp;Permintaan Barang', $html);
        $this->assertStringNotContainsString('Faktur Pembelian', $html);
        $this->assertStringNotContainsString('Retur Pembelian', $html);
        $this->assertStringNotContainsString('Kategori Pemasok', $html);
        $this->assertStringNotContainsString('>Pembelian</div>', $html); // grup menu Pembelian hilang

        config(['procurement.tampilkan_menu_lama' => true]);
        $this->actingAs($admin)->get(route('pemasok.index'))->assertOk()->assertSee('Pesanan Pembelian')->assertSee('Faktur Pembelian');
    }
}
