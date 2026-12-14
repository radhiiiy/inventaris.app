<?php

namespace Tests\Feature;

use App\Models\GoodsDelivery;
use App\Models\GoodsReturn;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Stock;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function u(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    /** Buat PR yang sudah diupload & (opsional) disetujui penuh */
    private function pr(array $items, bool $approved = true, bool $submitted = true): PurchaseRequest
    {
        $pr = PurchaseRequest::create([
            'user_id' => $this->u('dek')->id, 'kapal' => 'Trimas Laila', 'departemen' => 'dek',
            'status' => 'menunggu_diproses', 'submitted_at' => $submitted ? now() : null,
        ]);
        foreach ($items as $i) {
            $pr->items()->create($i + ['satuan' => 'pcs', 'part_number' => null]);
        }
        if ($approved) {
            $pr->approvals()->update(['status' => 'disetujui', 'diputuskan_at' => now()]);
        }

        return $pr->fresh(['items', 'approvals']);
    }

    private function stock(string $nama, int $qty): Stock
    {
        $s = Stock::create(['nama_barang' => $nama, 'satuan' => 'pcs', 'qty' => 0]);
        $s->tambah($qty, 'manual', null, 'seed');

        return $s;
    }

    private function poDariPr(PurchaseRequest $pr, int $qty): PurchaseOrder
    {
        $this->actingAs($this->u('gudang'))->post(route('purchase-orders.store'), [
            'asal_po' => 'pr', 'purchase_request_id' => $pr->id,
            'items' => [['nama_barang' => $pr->items[0]->nama_barang, 'qty' => $qty, 'satuan' => 'pcs', 'vendor' => 'V1']],
        ]);
        $po = PurchaseOrder::firstOrFail();
        $po->update(['status' => 'dikirim_ke_gudang']);

        return $po;
    }

    // ---------- Kirim langsung ----------

    public function test_kirim_langsung_tanpa_stok_ditolak_dan_tidak_membuat_surat_jalan(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 5]]);
        $r = $this->actingAs($this->u('gudang'))->post(route('purchase-requests.kirim-langsung', $pr), ['item_ids' => [$pr->items[0]->id]]);

        $r->assertSessionHasErrors();
        $this->assertSame(0, GoodsDelivery::count(), 'Surat jalan hantu dibuat walau stok tidak ada');
        $this->assertNull($pr->items[0]->fresh()->sumber);
    }

    public function test_kirim_langsung_klik_ganda_tidak_mengirim_dua_kali(): void
    {
        $this->stock('Oli', 10);
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('purchase-requests.kirim-langsung', $pr), ['item_ids' => [$pr->items[0]->id]]);
        $g->post(route('purchase-requests.kirim-langsung', $pr), ['item_ids' => [$pr->items[0]->id]]);

        $this->assertSame(1, GoodsDelivery::count());
        $this->assertSame(0, (int) Stock::first()->qty);
    }

    public function test_undo_kirim_langsung_mengembalikan_item_dan_status_pr(): void
    {
        $this->stock('Oli', 10);
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $this->actingAs($this->u('gudang'))->post(route('purchase-requests.kirim-langsung', $pr), ['item_ids' => [$pr->items[0]->id]]);
        $gd = GoodsDelivery::firstOrFail();
        $this->actingAs($this->u('admin'))->post(route('goods-deliveries.revert-kirim', $gd));

        $this->assertNull($pr->items[0]->fresh()->sumber, 'sumber tidak direset setelah undo');
        $this->assertSame('menunggu_diproses', $pr->fresh()->status);
        $this->assertSame(10, (int) Stock::first()->qty);
    }

    public function test_alur_campuran_pr_tetap_bisa_dibuatkan_po_untuk_sisa_item(): void
    {
        $this->stock('Oli', 10);
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10], ['nama_barang' => 'Filter', 'qty' => 2]]);
        $this->actingAs($this->u('gudang'))->post(route('purchase-requests.kirim-langsung', $pr), ['item_ids' => [$pr->items[0]->id]]);

        $this->get(route('purchase-requests.show', $pr))->assertSee(route('purchase-orders.create', ['purchase_request_id' => $pr->id]), false);
        $form = $this->get(route('purchase-orders.create', ['purchase_request_id' => $pr->id]));
        $form->assertSee('Filter');
        $this->assertStringNotContainsString('"nama_barang":"Oli"', $form->getContent(), 'Item yang sudah dikirim dari stok ikut terisi di form PO');
    }

    // ---------- Approval ----------

    public function test_revert_approval_tidak_membuka_pr_selama_masih_ada_penolakan_lain(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 1]], false);
        $this->actingAs($this->u('kapten'))->post(route('purchase-requests.approve', $pr));
        $this->actingAs($this->u('dpa'))->post(route('purchase-requests.reject-approval', $pr), ['catatan' => 'tidak perlu']);
        $this->assertSame('ditolak', $pr->fresh()->status);

        $this->actingAs($this->u('kapten'))->post(route('purchase-requests.revert-approval', $pr));
        $this->assertSame('ditolak', $pr->fresh()->status, 'PR dibuka padahal DPA masih menolak');
    }

    public function test_approver_tidak_bisa_approve_draft_yang_belum_diupload(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 1]], false, false);
        $this->actingAs($this->u('dpa'))->post(route('purchase-requests.approve', $pr));
        $this->assertSame('menunggu', $pr->approvals()->where('role', 'dpa')->first()->status);
    }

    public function test_approval_tidak_bisa_dibatalkan_setelah_po_dibuat(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 1]]);
        $this->actingAs($this->u('gudang'))->post(route('purchase-orders.store'), [
            'asal_po' => 'pr', 'purchase_request_id' => $pr->id,
            'items' => [['nama_barang' => 'Oli', 'qty' => 1, 'satuan' => 'pcs', 'vendor' => 'V1']],
        ]);
        $this->actingAs($this->u('dpa'))->post(route('purchase-requests.revert-approval', $pr));
        $this->assertSame('disetujui', $pr->approvals()->where('role', 'dpa')->first()->status);
    }

    // ---------- PO ----------

    public function test_vendor_beda_huruf_besar_kecil_tetap_satu_po(): void
    {
        $this->actingAs($this->u('gudang'))->post(route('purchase-orders.store'), [
            'asal_po' => 'langsung',
            'items' => [
                ['nama_barang' => 'A', 'qty' => 1, 'satuan' => 'pcs', 'vendor' => 'PT Abadi'],
                ['nama_barang' => 'B', 'qty' => 1, 'satuan' => 'pcs', 'vendor' => 'pt abadi '],
            ],
        ]);
        $this->assertSame(1, PurchaseOrder::count());
    }

    public function test_harga_terlalu_besar_memberi_error_validasi_bukan_500(): void
    {
        $r = $this->actingAs($this->u('gudang'))->post(route('purchase-orders.store'), [
            'asal_po' => 'langsung',
            'items' => [['nama_barang' => 'A', 'qty' => 1, 'satuan' => 'pcs', 'harga_satuan' => '99999999999999999']],
        ]);
        $r->assertSessionHasErrors();
    }

    public function test_po_tidak_bisa_dibuat_dua_kali_untuk_item_pr_yang_sama(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 1]]);
        $data = ['asal_po' => 'pr', 'purchase_request_id' => $pr->id,
            'items' => [['nama_barang' => 'Oli', 'qty' => 1, 'satuan' => 'pcs', 'vendor' => 'V1']]];
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('purchase-orders.store'), $data);
        $g->post(route('purchase-orders.store'), $data);
        $this->assertSame(1, PurchaseOrder::count(), 'PO ganda untuk item PR yang sama');
    }

    public function test_status_po_tidak_bisa_maju_jika_semua_barang_masih_pending_vendor(): void
    {
        $this->actingAs($this->u('gudang'))->post(route('purchase-orders.store'), [
            'asal_po' => 'langsung', 'items' => [['nama_barang' => 'A', 'qty' => 1, 'satuan' => 'pcs']],
        ]);
        $po = PurchaseOrder::firstOrFail();
        $this->actingAs($this->u('gudang'))->post(route('purchase-orders.update-status', $po));
        $this->assertSame('dibuat', $po->fresh()->status);
    }

    // ---------- Penerimaan & Pengiriman ----------

    public function test_penerimaan_sebagian_bisa_dilanjutkan_dari_ui(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $po = $this->poDariPr($pr, 10);
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 4]]]);
        $this->assertSame('barang_diterima', $po->fresh()->status);

        $g->get(route('purchase-orders.show', $po))->assertSee(route('goods-receipts.create', $po), false);
    }

    public function test_penerimaan_susulan_tidak_menimpa_status_dikirim_ke_kapal(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $po = $this->poDariPr($pr, 10);
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 5]]]);
        $g->post(route('goods-deliveries.store', $po), ['tanggal_kirim' => '2026-01-02', 'items' => [['id' => $po->items[0]->id, 'qty_kirim' => 5]]]);
        $this->assertSame('dikirim_ke_kapal', $po->fresh()->status);
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-03', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 5]]]);
        $this->assertSame('dikirim_ke_kapal', $po->fresh()->status);
    }

    public function test_undo_kirim_mengembalikan_status_po_ke_barang_diterima(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $po = $this->poDariPr($pr, 10);
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 10]]]);
        $g->post(route('goods-deliveries.store', $po), ['tanggal_kirim' => '2026-01-02', 'items' => [['id' => $po->items[0]->id, 'qty_kirim' => 10]]]);
        $g->post(route('goods-deliveries.revert-kirim', GoodsDelivery::firstOrFail()));
        $this->assertSame('barang_diterima', $po->fresh()->status);
    }

    public function test_kirim_ke_kapal_saat_stok_kurang_memberi_pesan_bukan_500(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $po = $this->poDariPr($pr, 10);
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 10]]]);
        Stock::first()->update(['qty' => 3]); // stok terpakai/disesuaikan

        $r = $g->post(route('goods-deliveries.store', $po), ['tanggal_kirim' => '2026-01-02', 'items' => [['id' => $po->items[0]->id, 'qty_kirim' => 10]]]);
        $r->assertRedirect();
        $r->assertSessionHas('error');
        $this->assertSame(0, GoodsDelivery::count());
        $this->assertSame(0, (int) $po->items[0]->fresh()->qty_terkirim);
        $this->assertSame(3, (int) Stock::first()->qty);
    }

    public function test_barang_masuk_ditolak_jika_po_belum_sampai_tahap_gudang(): void
    {
        $this->actingAs($this->u('gudang'))->post(route('purchase-orders.store'), [
            'asal_po' => 'langsung', 'items' => [['nama_barang' => 'A', 'qty' => 2, 'satuan' => 'pcs', 'vendor' => 'V']],
        ]);
        $po = PurchaseOrder::firstOrFail();
        $this->actingAs($this->u('gudang'))->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 2]]]);
        $this->assertSame(0, Stock::count(), 'Barang diterima padahal PO baru berstatus dibuat');
    }

    // ---------- Retur ----------

    public function test_revert_retur_ditolak_bila_stok_sudah_terpakai(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 10]]);
        $po = $this->poDariPr($pr, 10);
        $g = $this->actingAs($this->u('gudang'));
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 10]]]);
        $g->post(route('goods-deliveries.store', $po), ['tanggal_kirim' => '2026-01-02', 'items' => [['id' => $po->items[0]->id, 'qty_kirim' => 10]]]);
        $gd = GoodsDelivery::firstOrFail();
        $gd->update(['status' => 'selesai']);
        $this->actingAs($this->u('dek'))->post(route('goods-deliveries.lapor-retur', $gd), ['goods_delivery_item_id' => $gd->items[0]->id, 'qty_lebih' => 3]);
        $retur = GoodsReturn::firstOrFail();
        $this->actingAs($this->u('gudang'))->post(route('returns.konfirmasi', $retur));
        $this->assertSame(3, (int) Stock::first()->qty);
        Stock::first()->update(['qty' => 1]);

        $r = $this->actingAs($this->u('gudang'))->post(route('returns.revert', $retur));
        $r->assertSessionHasErrors('retur');
        $this->assertSame('selesai', $retur->fresh()->status);
        $this->assertSame(1, (int) Stock::first()->qty);
    }

    // ---------- Stok, laporan, auth ----------

    public function test_penyesuaian_stok_admin_tercatat_di_riwayat(): void
    {
        $s = $this->stock('Oli', 5);
        $this->actingAs($this->u('admin'))->patch(route('stocks.update', $s), ['qty' => 8]);
        $this->assertSame(8, (int) $s->fresh()->qty);
        $this->assertSame(2, $s->movements()->count(), 'Penyesuaian tidak tercatat sebagai pergerakan stok');
    }

    public function test_koreksi_qty_tidak_menghapus_part_number(): void
    {
        $s = Stock::create(['nama_barang' => 'Filter', 'part_number' => 'PN-77', 'satuan' => 'pcs', 'qty' => 2]);
        $this->actingAs($this->u('admin'))->patch(route('stocks.update', $s), ['qty' => 9]);
        $this->assertSame('PN-77', $s->fresh()->part_number);
        $this->assertSame(9, (int) $s->fresh()->qty);
    }

    public function test_kartu_stok_bisa_dibuka(): void
    {
        $s = $this->stock('Oli', 5);
        $this->actingAs($this->u('gudang'))->get(route('stocks.show', $s))->assertOk()->assertSee('Oli');
    }

    public function test_laporan_tidak_menampilkan_draft_pr_orang_lain(): void
    {
        $pr = $this->pr([['nama_barang' => 'RAHASIA-ITEM', 'qty' => 1]], false, false);
        $this->actingAs($this->u('gudang'))->get(route('laporan.index'))->assertDontSee($pr->kode);
    }

    public function test_dashboard_approver_tidak_menghitung_pr_ditolak_sebagai_menunggu(): void
    {
        $pr = $this->pr([['nama_barang' => 'Oli', 'qty' => 1]], false);
        $this->actingAs($this->u('dpa'))->post(route('purchase-requests.reject-approval', $pr), ['catatan' => 'x']);
        $resp = $this->actingAs($this->u('kapten'))->get(route('dashboard'));
        $this->assertSame(0, $resp->viewData('prStats')['pr_menunggu_approval_saya']);
    }

    public function test_pr_dengan_barang_kembar_digabung(): void
    {
        $this->actingAs($this->u('dek'))->post(route('purchase-requests.store'), [
            'kapal' => 'Trimas Laila', 'departemen' => 'dek',
            'items' => [
                ['nama_barang' => 'Oli', 'qty' => 2, 'satuan' => 'pcs'],
                ['nama_barang' => 'oli ', 'qty' => 3, 'satuan' => 'pcs'],
            ],
        ]);
        $pr = PurchaseRequest::firstOrFail();
        $this->assertSame(1, $pr->items()->count());
        $this->assertSame(5, (int) $pr->items()->first()->qty);
    }

    public function test_login_dibatasi_setelah_banyak_percobaan_gagal(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => 'dek@Trimas.com', 'password' => 'salah']);
        }
        $this->post('/login', ['email' => 'dek@Trimas.com', 'password' => 'Trimas-dek2026'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_seeder_aman_dijalankan_ulang(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(7, User::count());
    }
}
