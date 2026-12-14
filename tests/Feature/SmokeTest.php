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

/** Membuka semua halaman utama untuk setiap role pada data yang lengkap - menangkap error Blade/query. */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_semua_halaman_terbuka_untuk_semua_role(): void
    {
        $this->seed(DatabaseSeeder::class);
        $u = fn (string $r) => User::where('role', $r)->firstOrFail();

        $stok = Stock::create(['nama_barang' => 'Oli', 'satuan' => 'ltr', 'qty' => 0]);
        $stok->tambah(5, 'manual', null, 'awal');

        $mk = function (array $items, bool $submit = true) use ($u) {
            $pr = PurchaseRequest::create(['user_id' => $u('dek')->id, 'kapal' => 'Trimas Laila', 'departemen' => 'dek', 'status' => 'menunggu_diproses', 'submitted_at' => $submit ? now() : null]);
            foreach ($items as $i) { $pr->items()->create($i + ['satuan' => 'pcs']); }
            return $pr;
        };

        $prDraft = $mk([['nama_barang' => 'Tali', 'qty' => 1]], false);
        $prBaru = $mk([['nama_barang' => 'Kabel', 'qty' => 1]]);
        $pr = $mk([['nama_barang' => 'Oli', 'qty' => 5], ['nama_barang' => 'Filter', 'part_number' => 'PN1', 'qty' => 10]]);
        $pr->approvals()->update(['status' => 'disetujui', 'diputuskan_at' => now()]);

        $g = $this->actingAs($u('gudang'));
        $g->post(route('purchase-requests.kirim-langsung', $pr), ['item_ids' => [$pr->items[0]->id]]);
        $g->post(route('purchase-orders.store'), ['asal_po' => 'pr', 'purchase_request_id' => $pr->id, 'items' => [
            ['nama_barang' => 'Filter', 'part_number' => 'PN1', 'qty' => 10, 'satuan' => 'pcs', 'vendor' => 'PT A', 'harga_satuan' => 1500.5],
            ['nama_barang' => 'Extra', 'qty' => 2, 'satuan' => 'pcs'],
        ]]);
        $po = PurchaseOrder::where('purchase_request_id', $pr->id)->whereNotNull('vendor_id')->firstOrFail();
        $po->update(['status' => 'dikirim_ke_gudang']);
        $g->post(route('goods-receipts.store', $po), ['tanggal_terima' => '2026-01-01', 'items' => [['id' => $po->items[0]->id, 'qty_terima' => 6]]]);
        $g->post(route('goods-deliveries.store', $po), ['tanggal_kirim' => '2026-01-02', 'items' => [['id' => $po->items[0]->id, 'qty_kirim' => 3]]]);
        $gd = GoodsDelivery::where('purchase_order_id', $po->id)->firstOrFail();
        $gdLangsung = GoodsDelivery::whereNull('purchase_order_id')->firstOrFail();
        $gdLangsung->update(['status' => 'selesai']);
        $this->actingAs($u('dek'))->post(route('goods-deliveries.lapor-retur', $gdLangsung), ['goods_delivery_item_id' => $gdLangsung->items[0]->id, 'qty_lebih' => 1]);
        $this->assertSame(1, GoodsReturn::count());

        $urls = [
            '/dashboard', '/purchase-requests', '/purchase-requests?status=ditolak&q=a%25', '/purchase-requests/create',
            "/purchase-requests/{$pr->id}", "/purchase-requests/{$prBaru->id}", "/purchase-requests/{$prDraft->id}",
            "/purchase-requests/{$prDraft->id}/edit", "/purchase-requests/{$pr->id}/cetak",
            '/purchase-orders', '/purchase-orders?status=dibuat', '/purchase-orders/create',
            "/purchase-orders/create?purchase_request_id={$pr->id}", "/purchase-orders/create?purchase_request_id={$prBaru->id}",
            "/purchase-orders/{$po->id}", "/purchase-orders/{$po->id}/cetak",
            route('goods-receipts.create', $po, false), route('goods-deliveries.create', $po, false),
            "/goods-deliveries/{$gd->id}/cetak", '/returns', '/returns?status=selesai',
            '/stocks', '/stocks?stok=habis', '/stocks?stok=tersedia&q=oli', '/stocks/create', "/stocks/{$stok->id}", '/stocks/export',
            '/vendors', '/vendors?q=pt', '/laporan', '/laporan?dari=2020-01-01&sampai=2030-01-01',
            '/barang/search?q=ol',
        ];

        // Halaman kunci harus benar-benar TERBUKA (200) untuk gudang - bukan sekadar "tidak 500".
        foreach ($urls as $url) {
            // Dilewati: bukan halaman HTML, atau memang tertutup/dialihkan by design (buat/edit PR, PO dari PR yang sudah habis diproses/belum disetujui).
            if (str_contains($url, 'export') || str_contains($url, 'search') || str_contains($url, "/{$prDraft->id}")
                || $url === '/purchase-requests/create' || str_contains($url, "purchase_request_id={$prBaru->id}") || str_contains($url, "purchase_request_id={$pr->id}")) { continue; }
            $resp = $this->actingAs($u('gudang'))->get($url);
            $this->assertSame(200, $resp->getStatusCode(), "gudang GET $url -> " . $resp->getStatusCode());
        }

        $gagal = [];
        foreach (['admin', 'dek', 'logistik', 'gudang', 'dpa', 'kapten', 'kepala_cabang'] as $role) {
            $user = $u($role);
            foreach ($urls as $url) {
                $r = $this->actingAs($user)->get($url);
                if ($r->getStatusCode() >= 500) {
                    $msg = $r->exception ? get_class($r->exception) . ': ' . $r->exception->getMessage() : 'status ' . $r->getStatusCode();
                    $gagal[] = "[$role] $url -> " . substr($msg, 0, 220);
                }
            }
        }

        $this->assertSame([], $gagal, "Halaman error:\n" . implode("\n", $gagal));
    }
}
