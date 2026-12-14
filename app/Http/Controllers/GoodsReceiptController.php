<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\StatusLog;
use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsReceiptController extends Controller
{
    // Form "Barang Masuk" - hanya menampilkan item yang SUDAH ADA VENDORNYA.
    // Item yang masih pending (belum ada vendor) tidak bisa diterima dulu sampai vendornya ditentukan.
    public function create(PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_if($purchaseOrder->isDraft(), 403);

        $purchaseOrder->load('items.vendor');

        if (!in_array($purchaseOrder->status, ['dikirim_ke_gudang', 'barang_diterima', 'dikirim_ke_kapal'], true)) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'Barang belum bisa diterima: PO ini baru bisa diterima gudang setelah berstatus "Dikirim ke Gudang". Perbarui status PO sesuai progres vendor dulu.');
        }

        $itemsSiapTerima = $purchaseOrder->items->filter(fn ($item) => !$item->isPendingVendor() && $item->sisaDiterima() > 0);

        if ($itemsSiapTerima->isEmpty()) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'Tidak ada barang yang siap diterima. Pastikan vendor sudah ditentukan dan masih ada sisa barang yang belum diterima.');
        }

        return view('goods_receipts.create', compact('purchaseOrder', 'itemsSiapTerima'));
    }

    public function store(Request $request, PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_if($purchaseOrder->isDraft(), 403);

        $data = $request->validate([
            'tanggal_terima' => ['required', 'date'],
            'catatan' => ['nullable', 'string'],
            'berita_acara' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'exists:purchase_order_items,id'],
            'items.*.qty_terima' => ['required', 'integer', 'min:0'],
        ]);

        $dipangkas = [];

        $receipt = DB::transaction(function () use ($data, $purchaseOrder, $request, &$dipangkas) {
            // Kunci PO supaya penerimaan bersamaan (klik ganda) tidak melebihi sisa barang.
            $purchaseOrder = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->firstOrFail();

            if (!in_array($purchaseOrder->status, ['dikirim_ke_gudang', 'barang_diterima', 'dikirim_ke_kapal'], true)) {
                throw ValidationException::withMessages([
                    'items' => 'Barang belum bisa diterima: PO ini baru bisa diterima gudang setelah berstatus "Dikirim ke Gudang".',
                ]);
            }

            $receipt = GoodsReceipt::create([
                'purchase_order_id' => $purchaseOrder->id,
                'diterima_oleh' => Auth::id(),
                'tanggal_terima' => $data['tanggal_terima'],
                'berita_acara_path' => null,
                'catatan' => $data['catatan'] ?? null,
            ]);

            $adaYangDiterima = false;

            foreach ($data['items'] as $row) {
                $qtyTerima = (int) $row['qty_terima'];
                if ($qtyTerima <= 0) {
                    continue;
                }

                $poItem = $purchaseOrder->items()->whereKey($row['id'])->lockForUpdate()->first();
                // barang yang belum ada vendornya (pending) tidak boleh diterima
                if (!$poItem || $poItem->isPendingVendor()) {
                    continue;
                }

                $sisa = $poItem->sisaDiterima();
                if ($qtyTerima > $sisa) {
                    $dipangkas[] = "{$poItem->nama_barang} (diinput {$qtyTerima}, sisa PO {$sisa})";
                }
                $qtyTerima = min($qtyTerima, $sisa);
                if ($qtyTerima <= 0) {
                    continue;
                }

                $adaYangDiterima = true;

                // Barang dengan nama sama tapi part number berbeda dianggap barang yang
                // berbeda (part number boleh kosong) - jadi dicocokkan berdua sekaligus.
                $stock = Stock::firstOrCreate(
                    ['nama_barang' => $poItem->nama_barang, 'part_number' => Stock::normalizePartNumber($poItem->part_number)],
                    ['satuan' => $poItem->satuan, 'qty' => 0]
                );
                $stock->tambah($qtyTerima, 'goods_receipt', $receipt->id, 'Barang masuk dari PO ' . $purchaseOrder->kode);

                $receipt->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'nama_barang' => $poItem->nama_barang,
                    'qty' => $qtyTerima,
                    'satuan' => $poItem->satuan,
                ]);

                $poItem->increment('qty_diterima', $qtyTerima);
            }

            if (!$adaYangDiterima) {
                throw ValidationException::withMessages([
                    'items' => 'Tidak ada barang yang diterima. Isi minimal 1 qty penerimaan (maksimal sebesar sisa yang belum diterima).',
                ]);
            }

            // File berita acara disimpan SETELAH semua validasi lolos, supaya tidak ada file yatim
            // kalau penerimaan dibatalkan.
            if ($request->hasFile('berita_acara')) {
                $receipt->update(['berita_acara_path' => $request->file('berita_acara')->store('berita-acara', 'public')]);
            }

            if ($purchaseOrder->dariPR()) {
                // Status hanya dimajukan dari "Dikirim ke Gudang"; kalau PO sudah lebih jauh
                // (mis. sebagian sudah dikirim ke kapal) penerimaan susulan tidak memundurkan statusnya.
                if ($purchaseOrder->status === 'dikirim_ke_gudang') {
                    StatusLog::catat(PurchaseOrder::class, $purchaseOrder->id, $purchaseOrder->status, 'barang_diterima', 'maju', 'Barang diterima gudang');
                    $purchaseOrder->update(['status' => 'barang_diterima']);
                }
            } else {
                // PO Langsung (tanpa PR): selesai (draft) kalau SEMUA item sudah lengkap diterima
                // dan tidak ada lagi item yang masih pending vendor.
                $purchaseOrder->refresh()->load('items');
                $semuaLengkap = !$purchaseOrder->adaItemPendingVendor()
                    && $purchaseOrder->items->every(fn ($i) => $i->sudahLengkapDiterima());

                if ($semuaLengkap) {
                    $purchaseOrder->update(['status' => 'draft', 'draft_at' => now()]);
                }
            }

            return $receipt;
        });

        $purchaseOrder->refresh();
        $pesan = $purchaseOrder->isDraft()
            ? 'Barang berhasil diterima & stok gudang diperbarui. PO ini tanpa PR dan sudah lengkap, otomatis selesai dan dipindah ke Draft (lihat halaman Laporan).'
            : 'Barang berhasil diterima. Stok gudang telah diperbarui.';

        if ($dipangkas) {
            $pesan .= ' Catatan: qty otomatis disesuaikan ke sisa PO untuk ' . implode('; ', $dipangkas) . '.';
        }

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('success', $pesan);
    }
}
