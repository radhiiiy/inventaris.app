<?php

namespace App\Http\Controllers;

use App\Models\GoodsDelivery;
use App\Models\GoodsReturn;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Stock;
use App\Models\StatusLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GoodsDeliveryController extends Controller
{
    // Form pilih barang & qty yang mau dikirim ke kapal sekarang.
    // Barang boleh dikirim tidak lengkap (parsial) - sisanya dikirim menyusul di kesempatan berikutnya.
    // Barang yang masih PENDING VENDOR tidak ikut sama sekali di form ini - baru akan muncul
    // setelah vendornya ditentukan (tetap di PO yang sama) dan diterima gudang.
    public function create(PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_unless($purchaseOrder->dariPR(), 403, 'PO Langsung (tanpa PR) tidak melalui alur kirim ke kapal.');
        abort_if($purchaseOrder->isDraft(), 403);

        $pr = $purchaseOrder->purchaseRequest;
        abort_unless($pr->isFullyApproved(), 403,
            "Barang belum bisa dikirim ke kapal. Approval PR {$pr->kode} belum lengkap ({$pr->ringkasanApproval()}: DPA, Kapten, Kepala Cabang).");

        $purchaseOrder->load('items.vendor');

        if (!$purchaseOrder->adaItemSiapDikirim()) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'Belum ada barang yang siap dikirim. Barang harus sudah ada vendornya dan sudah diterima gudang terlebih dahulu.');
        }

        // PERBAIKAN: barang yang SUDAH LENGKAP terkirim pada pengiriman sebelumnya tidak ikut
        // ditampilkan lagi di sini. Sebelumnya baris ini tetap muncul (disabled, qty 0), tapi input
        // tersembunyi "id" tetap terkirim ke server tanpa "qty_kirim" (karena inputnya disabled),
        // sehingga bisa membuat validasi gagal / barang itu seolah "ikut" diproses lagi padahal
        // seharusnya sudah selesai. Sekarang hanya barang yang MASIH ADA SISA untuk dikirim (belum
        // lengkap terkirim) yang muncul di form "Kirim ke Kapal" ini.
        $itemsSiapDikirim = $purchaseOrder->itemsSudahAdaVendor()
            ->reject(fn ($item) => $item->sudahLengkapTerkirim())
            ->values();

        return view('goods_deliveries.create', compact('purchaseOrder', 'itemsSiapDikirim'));
    }

    // Kirim barang ke kapal - boleh sebagian (parsial), sisanya tetap tercatat & mengingatkan
    // sampai semua item benar-benar lengkap terkirim.
    public function store(Request $request, PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_unless($purchaseOrder->dariPR(), 403, 'PO Langsung (tanpa PR) tidak melalui alur kirim ke kapal.');

        $pr = $purchaseOrder->purchaseRequest;
        abort_unless($pr->isFullyApproved(), 403,
            "Barang belum bisa dikirim ke kapal. Approval PR {$pr->kode} belum lengkap ({$pr->ringkasanApproval()}: DPA, Kapten, Kepala Cabang).");

        $data = $request->validate([
            'tanggal_kirim' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'exists:purchase_order_items,id'],
            'items.*.qty_kirim' => ['required', 'integer', 'min:0'],
        ]);

        $delivery = DB::transaction(function () use ($data, $purchaseOrder) {
            // Kunci baris PO supaya klik ganda / request bersamaan tidak membuat surat jalan dobel
            $locked = PurchaseOrder::whereKey($purchaseOrder->id)->lockForUpdate()->first();

            if ($locked->isDraft()) {
                abort(409, 'PO ini sudah selesai (draft).');
            }

            $delivery = GoodsDelivery::create([
                'purchase_request_id' => $purchaseOrder->purchase_request_id,
                'purchase_order_id' => $purchaseOrder->id,
                'dikirim_oleh' => Auth::id(),
                'tanggal_kirim' => $data['tanggal_kirim'],
                'status' => 'dikirim_ke_kapal',
            ]);

            $adaYangDikirim = false;

            foreach ($data['items'] as $row) {
                $qtyKirim = (int) $row['qty_kirim'];
                if ($qtyKirim <= 0) {
                    continue;
                }

                $poItem = $purchaseOrder->items()->whereKey($row['id'])->lockForUpdate()->first();
                if (!$poItem || $poItem->isPendingVendor()) {
                    continue;
                }

                // barang cuma boleh dikirim sebesar yang sudah benar-benar ada di gudang (sudah diterima dari vendor)
                $qtyKirim = min($qtyKirim, $poItem->siapDikirim());
                if ($qtyKirim <= 0) {
                    continue;
                }

                $adaYangDikirim = true;

                $stock = Stock::cari($poItem->nama_barang, $poItem->part_number);
                if ($stock) {
                    $stock->kurangi($qtyKirim, 'goods_delivery', $delivery->id, 'Kirim ke kapal untuk ' . $purchaseOrder->purchaseRequest->kode);
                }

                $delivery->items()->create([
                    'purchase_order_item_id' => $poItem->id,
                    'nama_barang' => $poItem->nama_barang,
                    'part_number' => $poItem->part_number,
                    'qty' => $qtyKirim,
                    'satuan' => $poItem->satuan,
                ]);

                $poItem->increment('qty_terkirim', $qtyKirim);
            }

            if (!$adaYangDikirim) {
                abort(422, 'Tidak ada barang yang dikirim. Isi minimal 1 qty pengiriman.');
            }

            // PO terkunci di status "dikirim_ke_kapal" selama masih ada proses pengiriman berjalan.
            // Statusnya baru berubah jadi Draft/Selesai setelah SEMUA item lengkap terkirim & dikonfirmasi kapal.
            $locked->update(['status' => 'dikirim_ke_kapal']);
            $purchaseOrder->purchaseRequest()->update(['status' => 'diproses']);

            return $delivery;
        });

        $purchaseOrder->refresh()->load('items');
        $pesan = $purchaseOrder->sudahLengkapTerkirim()
            ? 'Surat Jalan dibuat, seluruh barang PO ini sudah terkirim ke kapal. Menunggu konfirmasi barang sampai di kapal.'
            : 'Surat Jalan dibuat, sebagian barang dikirim ke kapal. Sisa barang yang belum terkirim akan tetap diingatkan sampai lengkap.';

        return redirect()->route('goods-deliveries.cetak', $delivery)->with('success', $pesan);
    }

    // Cetak Surat Jalan (SPPB) - dibuka otomatis begitu barang dikirim,
    // dan bisa dibuka kembali kapan saja dari halaman detail PR.
    public function cetak(GoodsDelivery $goodsDelivery)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $goodsDelivery->load(['items', 'purchaseRequest', 'purchaseOrder', 'pengirim']);

        return view('goods_deliveries.cetak', compact('goodsDelivery'));
    }

    // Konfirmasi barang diterima kapal. PR & PO terkait baru dianggap benar-benar SELESAI
    // (masuk Draft/Laporan) jika SEMUA item sudah lengkap terkirim & semua surat jalan sudah dikonfirmasi.
    // Jika masih ada barang yang kurang lengkap, PR/PO tetap berstatus "diproses" dan akan terus
    // ditandai dengan reminder sampai benar-benar lengkap.
    //
    // ATURAN BARU: konfirmasi "barang sudah sampai di kapal" hanya boleh dilakukan setelah
    // SELURUH barang pada PR terkait (dari semua PO / semua vendor / kirim langsung) sudah
    // terkirim ke kapal - tidak boleh dikonfirmasi kalau baru sebagian barang yang terkirim.
    public function konfirmasiTerima(GoodsDelivery $goodsDelivery)
    {
        $user = Auth::user();
        abort_unless($user->canConfirmDiterimaKapal(), 403);
        abort_if($goodsDelivery->status !== 'dikirim_ke_kapal', 403);

        $purchaseRequest = $goodsDelivery->purchaseRequest()
            ->with(['items', 'purchaseOrders.items'])
            ->first();

        abort_if($user->isDek() && $purchaseRequest && $purchaseRequest->user_id !== $user->id, 403,
            'Anda hanya bisa mengonfirmasi barang sampai kapal untuk Purchase Request milik Anda sendiri.');

        if ($purchaseRequest && !$purchaseRequest->semuaBarangSudahTerkirim()) {
            return back()->with('error', 'Konfirmasi belum bisa dilakukan. Masih ada barang lain pada Purchase Request '
                . $purchaseRequest->kode . ' yang belum terkirim ke kapal. Konfirmasi "Barang Sampai di Kapal" baru bisa '
                . 'dilakukan setelah SEMUA barang pada PR ini terkirim semua.');
        }

        DB::transaction(function () use ($goodsDelivery) {
            $goodsDelivery->update([
                'status' => 'selesai',
                'diterima_at' => now(),
            ]);

            $pr = $goodsDelivery->purchaseRequest()->first();
            $po = $goodsDelivery->purchase_order_id ? $goodsDelivery->purchaseOrder()->with(['items', 'goodsDeliveries'])->first() : null;

            // PO terkait selesai (draft) hanya jika seluruh itemnya sudah lengkap terkirim
            // DAN tidak ada lagi surat jalan yang masih menunggu konfirmasi.
            if ($po) {
                $po->refresh()->load(['items', 'goodsDeliveries']);
                if ($po->sudahLengkapTerkirim() && !$po->adaPengirimanBelumDikonfirmasi()) {
                    $po->update(['status' => 'draft', 'draft_at' => now()]);
                }
            }

            // PR selesai (draft) hanya jika SEMUA PO terkait sudah draft (lengkap)
            // dan semua pengiriman langsung dari stok gudang (tanpa PO) sudah dikonfirmasi.
            if ($pr) {
                $pr->refresh()->load(['purchaseOrders', 'goodsDeliveries']);
                if ($pr->isSemuaLengkap()) {
                    $pr->update(['status' => 'draft', 'draft_at' => now()]);
                }
            }
        });

        $goodsDelivery->refresh();
        $sudahLengkap = !$goodsDelivery->purchase_order_id
            || $goodsDelivery->purchaseOrder()->first()?->fresh()->isDraft();

        $pesan = $sudahLengkap
            ? 'Barang telah dikonfirmasi diterima oleh kapal. Semua barang lengkap, PR & PO terkait diarsipkan ke Draft.'
            : 'Barang pada surat jalan ini telah dikonfirmasi diterima kapal. Namun masih ada barang lain yang belum lengkap terkirim, PR/PO masih berjalan dengan reminder.';

        return back()->with('success', $pesan);
    }

    // Kembalikan aksi "Kirim ke Kapal" kalau salah pencet - hanya bisa selama surat jalan
    // BELUM dikonfirmasi diterima kapal. Stok gudang & qty terkirim per item dikembalikan seperti semula.
    public function revertKirim(GoodsDelivery $goodsDelivery)
    {
        abort_unless(Auth::user()->canRevertStatus(), 403);
        abort_unless($goodsDelivery->status === 'dikirim_ke_kapal', 409,
            'Pengiriman ini tidak bisa dibatalkan (mungkin sudah dikonfirmasi diterima kapal).');

        DB::transaction(function () use ($goodsDelivery) {
            $goodsDelivery->load('items.purchaseOrderItem', 'purchaseOrder');

            foreach ($goodsDelivery->items as $item) {
                $stock = Stock::cari($item->nama_barang, $item->part_number);
                if ($stock) {
                    $stock->tambah($item->qty, 'goods_delivery_revert', $goodsDelivery->id, 'Batal kirim ke kapal (undo) ' . $goodsDelivery->kode);
                }
                if ($item->purchaseOrderItem) {
                    $item->purchaseOrderItem->decrement('qty_terkirim', $item->qty);
                }
            }

            $po = $goodsDelivery->purchaseOrder;
            StatusLog::catat(GoodsDelivery::class, $goodsDelivery->id, $goodsDelivery->status, 'dibatalkan', 'revert', 'Undo kirim ke kapal');

            $goodsDelivery->items()->delete();
            $goodsDelivery->delete();

            // Kalau PO ini sudah tidak ada barang yang terkirim sama sekali, kembalikan status ke "Dikirim ke Gudang"
            if ($po) {
                $po->refresh()->load('items');
                if ($po->items->every(fn ($i) => $i->qty_terkirim <= 0) && $po->status === 'dikirim_ke_kapal') {
                    $po->update(['status' => 'dikirim_ke_gudang']);
                }
            }
        });

        return redirect()->route('purchase-requests.index')
            ->with('success', 'Pengiriman ke kapal berhasil dibatalkan (undo). Stok & qty terkirim sudah dikembalikan seperti semula.');
    }

    // Kembalikan aksi "Konfirmasi Diterima Kapal" kalau salah pencet - PR/PO terkait yang
    // sempat diarsipkan ke Draft dikembalikan lagi ke status berjalan.
    public function revertKonfirmasi(GoodsDelivery $goodsDelivery)
    {
        // Khusus Dek & Admin - lihat User::canRevertKonfirmasiTerima().
        abort_unless(Auth::user()->canRevertKonfirmasiTerima(), 403);
        abort_unless($goodsDelivery->status === 'selesai', 409, 'Pengiriman ini belum dikonfirmasi diterima kapal.');

        DB::transaction(function () use ($goodsDelivery) {
            StatusLog::catat(GoodsDelivery::class, $goodsDelivery->id, $goodsDelivery->status, 'dikirim_ke_kapal', 'revert', 'Undo konfirmasi diterima kapal');

            $goodsDelivery->update(['status' => 'dikirim_ke_kapal', 'diterima_at' => null]);

            $po = $goodsDelivery->purchase_order_id ? $goodsDelivery->purchaseOrder()->first() : null;
            if ($po && $po->isDraft()) {
                $po->update(['status' => 'dikirim_ke_kapal', 'draft_at' => null]);
            }

            $pr = $goodsDelivery->purchaseRequest()->first();
            if ($pr && $pr->isDraft()) {
                $pr->update(['status' => 'diproses', 'draft_at' => null]);
            }
        });

        return back()->with('success', 'Konfirmasi "Diterima Kapal" dibatalkan (undo). PR/PO terkait dikembalikan ke status berjalan.');
    }

    // Fitur Retur: dilaporkan akun Dek (di kapal) atau Admin, dipakai ketika barang yang
    // sampai di kapal ternyata LEBIH banyak dari yang seharusnya (kelebihan kirim vendor/gudang).
    public function laporRetur(Request $request, GoodsDelivery $goodsDelivery)
    {
        $user = Auth::user();
        abort_unless($user->canReportReturn(), 403, 'Anda tidak memiliki akses untuk melaporkan retur.');
        abort_unless($goodsDelivery->bisaLaporRetur(), 409, 'Retur hanya bisa dilaporkan setelah barang dikonfirmasi diterima di kapal.');

        if ($user->isDek()) {
            $pr = $goodsDelivery->purchaseRequest()->first();
            abort_unless($pr && $pr->user_id === $user->id, 403, 'Anda hanya bisa melaporkan retur untuk Purchase Request milik Anda sendiri.');
        }

        $data = $request->validate([
            // WAJIB (bukan lagi nullable): dipakai untuk menemukan barisnya secara pasti,
            // karena beberapa barang di surat jalan bisa punya nama_barang yang sama
            // (dibedakan lewat part number) - mencocokkan lewat nama saja bisa salah ambil baris.
            'goods_delivery_item_id' => ['required', 'exists:goods_delivery_items,id'],
            'qty_lebih' => ['required', 'integer', 'min:1'],
            'alasan' => ['nullable', 'string', 'max:500'],
        ]);

        $itemTerkirim = $goodsDelivery->items()->whereKey($data['goods_delivery_item_id'])->first();
        abort_unless($itemTerkirim, 422, 'Barang tidak ditemukan pada surat jalan ini.');

        // Qty retur tidak boleh melebihi qty barang yang tercatat dikirim di surat jalan ini,
        // dikurangi qty yang sudah pernah dilaporkan retur sebelumnya untuk baris barang yang sama persis.
        $sudahDilaporkan = $goodsDelivery->returns()->where('goods_delivery_item_id', $itemTerkirim->id)->sum('qty_lebih');
        $sisaBolehRetur = max(0, $itemTerkirim->qty - $sudahDilaporkan);

        if ($data['qty_lebih'] > $sisaBolehRetur) {
            return back()->withInput()->withErrors([
                'qty_lebih' => "Qty retur untuk \"{$itemTerkirim->nama_barang}\" tidak boleh melebihi qty yang dikirim ({$itemTerkirim->qty} {$itemTerkirim->satuan}). Sisa yang masih bisa dilaporkan: {$sisaBolehRetur} {$itemTerkirim->satuan}.",
            ]);
        }

        $retur = GoodsReturn::create([
            'goods_delivery_id' => $goodsDelivery->id,
            'goods_delivery_item_id' => $itemTerkirim->id,
            'nama_barang' => $itemTerkirim->nama_barang,
            'satuan' => $itemTerkirim->satuan,
            'qty_lebih' => $data['qty_lebih'],
            'alasan' => $data['alasan'] ?? null,
            'status' => 'menunggu',
            'dilaporkan_oleh' => $user->id,
        ]);

        return back()->with('success', "Retur barang lebih untuk \"{$retur->nama_barang}\" berhasil dilaporkan dan menunggu ditindaklanjuti gudang/admin.");
    }
}
