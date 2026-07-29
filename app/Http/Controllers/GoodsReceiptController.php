<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GoodsReceiptController extends Controller
{
    // Form "Barang Masuk" - hanya menampilkan item yang SUDAH ADA VENDORNYA.
    // Item yang masih pending (belum ada vendor) tidak bisa diterima dulu sampai vendornya ditentukan.
    public function create(PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_if($purchaseOrder->isDraft(), 403);

        $purchaseOrder->load('items.vendor');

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

        $receipt = DB::transaction(function () use ($data, $purchaseOrder, $request) {
            $path = null;
            if ($request->hasFile('berita_acara')) {
                $path = $request->file('berita_acara')->store('berita-acara', 'public');
            }

            $receipt = GoodsReceipt::create([
                'purchase_order_id' => $purchaseOrder->id,
                'diterima_oleh' => Auth::id(),
                'tanggal_terima' => $data['tanggal_terima'],
                'berita_acara_path' => $path,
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

                $qtyTerima = min($qtyTerima, $poItem->sisaDiterima());
                if ($qtyTerima <= 0) {
                    continue;
                }

                $adaYangDiterima = true;

                // Barang dengan nama sama tapi part number berbeda dianggap barang yang
                // berbeda (part number boleh kosong) - jadi dicocokkan berdua sekaligus,
                // bukan hanya nama_barang, supaya tidak tertumpuk ke stok barang lain.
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
                abort(422, 'Tidak ada barang yang diterima. Isi minimal 1 qty penerimaan.');
            }

            if ($purchaseOrder->dariPR()) {
                // PO dari PR: masih menunggu tahap kirim ke kapal (bisa jadi sebagian item masih pending vendor)
                $purchaseOrder->update(['status' => 'barang_diterima']);
            } else {
                // PO Langsung (tanpa PR): PO baru selesai (draft) kalau SEMUA item (yang sudah ada vendor)
                // sudah lengkap diterima, dan tidak ada lagi item yang masih pending vendor.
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

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('success', $pesan);
    }
}
