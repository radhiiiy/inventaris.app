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
use Illuminate\Validation\ValidationException;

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

        // Stok gudang nyata per barang (stok dipakai bersama semua PO/pengiriman), supaya user langsung
        // tahu berapa yang benar-benar bisa dikirim dan tidak kena error "stok tidak cukup" saat simpan.
        $stokMap = $itemsSiapDikirim->mapWithKeys(
            fn ($item) => [$item->id => (int) (Stock::cari($item->nama_barang, $item->part_number)?->qty ?? 0)]
        );

        return view('goods_deliveries.create', compact('purchaseOrder', 'itemsSiapDikirim', 'stokMap'));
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

                // Stok gudang dipakai bersama oleh semua PO & pengiriman langsung. Kalau stok sudah terpakai
                // untuk keperluan lain, pengiriman dibatalkan dengan pesan jelas (bukan error 500).
                $stock = Stock::cari($poItem->nama_barang, $poItem->part_number);
                if (!$stock) {
                    throw ValidationException::withMessages([
                        'items' => "Barang \"{$poItem->nama_barang}\" tidak ditemukan di stok gudang, jadi tidak bisa dikirim. Periksa halaman Gudang.",
                    ]);
                }
                $stock->kurangi($qtyKirim, 'goods_delivery', $delivery->id, 'Kirim ke kapal untuk ' . $purchaseOrder->purchaseRequest->kode);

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
                throw ValidationException::withMessages([
                    'items' => 'Tidak ada barang yang dikirim. Isi minimal 1 qty pengiriman (maksimal sebesar stok yang sudah diterima gudang).',
                ]);
            }

            // PO terkunci di status "dikirim_ke_kapal" selama masih ada proses pengiriman berjalan.
            // Statusnya baru berubah jadi Draft/Selesai setelah SEMUA item lengkap terkirim & dikonfirmasi kapal.
            $locked->update(['status' => 'dikirim_ke_kapal']);
            $purchaseOrder->purchaseRequest()->where('status', '!=', 'diproses')->update(['status' => 'diproses']);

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

    // FITUR BARU - LANGKAH 1: pembuat PR (dek, di kapal) & admin upload foto/scan Surat Jalan
    // yang SUDAH DITANDATANGANI sebagai bukti barang sampai di kapal. Setelah diupload, statusnya
    // "menunggu_konfirmasi" - masih menunggu approval (DPA/Kapten/Kepala Cabang/admin) memeriksa &
    // menyetujui sebelum benar-benar dianggap "Diterima Kapal".
    //
    // ATURAN (tetap sama seperti sebelumnya): upload baru boleh dilakukan setelah SELURUH barang
    // pada PR terkait (dari semua PO / semua vendor / kirim langsung) sudah terkirim ke kapal.
    public function uploadSuratJalan(Request $request, GoodsDelivery $goodsDelivery)
    {
        $user = Auth::user();
        abort_unless($user->canUploadSuratJalanTerima(), 403);
        abort_if($goodsDelivery->status !== 'dikirim_ke_kapal', 403, 'Surat Jalan ini sudah diupload / sudah diproses sebelumnya.');

        $purchaseRequest = $goodsDelivery->purchaseRequest()
            ->with(['items', 'purchaseOrders.items'])
            ->first();

        abort_if($user->isDek() && $purchaseRequest && $purchaseRequest->user_id !== $user->id, 403,
            'Anda hanya bisa mengupload Surat Jalan untuk Purchase Request milik Anda sendiri.');

        if ($purchaseRequest && !$purchaseRequest->semuaBarangSudahTerkirim()) {
            return back()->with('error', 'Upload belum bisa dilakukan. Masih ada barang lain pada Purchase Request '
                . $purchaseRequest->kode . ' yang belum terkirim ke kapal. Upload Surat Jalan bertanda tangan baru bisa '
                . 'dilakukan setelah SEMUA barang pada PR ini terkirim semua.');
        }

        $data = $request->validate([
            'surat_jalan' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $path = $data['surat_jalan']->store('surat-jalan-ttd', 'public');

        $goodsDelivery->update([
            'surat_jalan_path' => $path,
            'status' => 'menunggu_konfirmasi',
            'diupload_oleh' => $user->id,
            'diupload_at' => now(),
        ]);

        StatusLog::catat(GoodsDelivery::class, $goodsDelivery->id, 'dikirim_ke_kapal', 'menunggu_konfirmasi', 'maju', 'Surat Jalan bertanda tangan diupload, menunggu approval konfirmasi diterima kapal');

        return back()->with('success', 'Surat Jalan bertanda tangan berhasil diupload. Menunggu approval konfirmasi "Diterima Kapal" dari DPA/Kapten/Kepala Cabang/admin.');
    }

    // Batalkan upload Surat Jalan kalau salah upload - hanya bisa selama masih "menunggu_konfirmasi"
    // (belum diapprove). Dilakukan oleh pengupload sendiri (dek pemilik PR) atau admin.
    public function batalUpload(GoodsDelivery $goodsDelivery)
    {
        $user = Auth::user();
        abort_unless($user->canUploadSuratJalanTerima(), 403);
        abort_if($goodsDelivery->status !== 'menunggu_konfirmasi', 409, 'Surat Jalan ini tidak dalam status menunggu konfirmasi.');

        $purchaseRequest = $goodsDelivery->purchaseRequest()->first();
        abort_if($user->isDek() && $purchaseRequest && $purchaseRequest->user_id !== $user->id, 403);

        if ($goodsDelivery->surat_jalan_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($goodsDelivery->surat_jalan_path);
        }

        $goodsDelivery->update([
            'surat_jalan_path' => null,
            'status' => 'dikirim_ke_kapal',
            'diupload_oleh' => null,
            'diupload_at' => null,
        ]);

        return back()->with('success', 'Upload Surat Jalan dibatalkan. Silakan upload ulang dokumen yang benar.');
    }

    // FITUR BARU - LANGKAH 2: akun approval (DPA/Kapten/Kepala Cabang) atau admin memeriksa
    // Surat Jalan bertanda tangan yang sudah diupload, lalu meng-APPROVE konfirmasi "Diterima
    // Kapal". Setelah ini baru PR & PO terkait dianggap benar-benar SELESAI (masuk Draft/Laporan)
    // jika SEMUA item sudah lengkap terkirim & semua surat jalan sudah dikonfirmasi.
    public function approveKonfirmasi(GoodsDelivery $goodsDelivery)
    {
        $user = Auth::user();
        abort_unless($user->canApproveKonfirmasiTerima(), 403);
        abort_if($goodsDelivery->status !== 'menunggu_konfirmasi', 403,
            'Konfirmasi ini belum bisa diapprove - Surat Jalan bertanda tangan belum diupload oleh pembuat PR.');

        DB::transaction(function () use ($goodsDelivery, $user) {
            // Kunci & cek ulang status di dalam transaksi supaya klik ganda tidak memproses dua kali.
            $goodsDelivery = GoodsDelivery::whereKey($goodsDelivery->id)->lockForUpdate()->firstOrFail();
            abort_if($goodsDelivery->status !== 'menunggu_konfirmasi', 409, 'Konfirmasi ini sudah diproses sebelumnya.');

            StatusLog::catat(GoodsDelivery::class, $goodsDelivery->id, 'menunggu_konfirmasi', 'selesai', 'maju', "Konfirmasi diterima kapal diapprove oleh {$user->name}");

            $goodsDelivery->update([
                'status' => 'selesai',
                'diterima_at' => now(),
                'disetujui_oleh' => $user->id,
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
            ? 'Konfirmasi "Diterima Kapal" diapprove. Semua barang lengkap, PR & PO terkait diarsipkan ke Draft.'
            : 'Konfirmasi "Diterima Kapal" pada surat jalan ini diapprove. Namun masih ada barang lain yang belum lengkap terkirim, PR/PO masih berjalan dengan reminder.';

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
            // Kunci & cek ulang status di dalam transaksi supaya klik ganda tidak mengembalikan stok dua kali.
            $goodsDelivery = GoodsDelivery::whereKey($goodsDelivery->id)->lockForUpdate()->firstOrFail();
            abort_if($goodsDelivery->status !== 'dikirim_ke_kapal', 409, 'Pengiriman ini sudah dibatalkan / diproses sebelumnya.');

            $goodsDelivery->load('items.purchaseOrderItem', 'purchaseOrder');
            $pr = $goodsDelivery->purchaseRequest()->with('items')->first();
            $langsung = is_null($goodsDelivery->purchase_order_id);

            foreach ($goodsDelivery->items as $item) {
                // Stok dikembalikan; kalau barisnya (nama + part number) tidak ada lagi, dibuat ulang.
                $stock = Stock::firstOrCreate(
                    ['nama_barang' => $item->nama_barang, 'part_number' => Stock::normalizePartNumber($item->part_number)],
                    ['satuan' => $item->satuan, 'qty' => 0]
                );
                $stock->tambah($item->qty, 'goods_delivery_revert', $goodsDelivery->id, 'Batal kirim ke kapal (undo) ' . $goodsDelivery->kode);

                if ($item->purchaseOrderItem) {
                    $item->purchaseOrderItem->update([
                        'qty_terkirim' => max(0, $item->purchaseOrderItem->qty_terkirim - $item->qty),
                    ]);
                }

                // Pengiriman langsung dari stok: item PR kembali "belum diproses" supaya bisa dikirim ulang / dipesan lewat PO.
                if ($langsung && $pr) {
                    $pr->items()->where('sumber', 'stok_gudang')
                        ->where('nama_barang', $item->nama_barang)
                        ->where('part_number', Stock::normalizePartNumber($item->part_number))
                        ->update(['sumber' => null]);
                }
            }

            $po = $goodsDelivery->purchaseOrder;
            StatusLog::catat(GoodsDelivery::class, $goodsDelivery->id, $goodsDelivery->status, 'dibatalkan', 'revert', 'Undo kirim ke kapal');

            $goodsDelivery->items()->delete();
            $goodsDelivery->delete();

            // Kalau PO ini sudah tidak ada barang yang terkirim sama sekali, status dikembalikan ke tahap
            // sebelum pengiriman: "Barang Diterima" kalau gudang sudah menerima barang, selain itu "Dikirim ke Gudang".
            if ($po) {
                $po->refresh()->load('items');
                if ($po->items->every(fn ($i) => $i->qty_terkirim <= 0) && $po->status === 'dikirim_ke_kapal') {
                    $kembali = $po->items->contains(fn ($i) => $i->qty_diterima > 0) ? 'barang_diterima' : 'dikirim_ke_gudang';
                    StatusLog::catat(PurchaseOrder::class, $po->id, $po->status, $kembali, 'revert', 'Undo kirim ke kapal');
                    $po->update(['status' => $kembali]);
                }
            }

            // PR yang tadinya hanya berjalan lewat pengiriman langsung kembali ke "menunggu diproses".
            if ($pr && $pr->status === 'diproses' && !$pr->purchaseOrders()->exists() && !$pr->goodsDeliveries()->exists()) {
                StatusLog::catat(PurchaseRequest::class, $pr->id, 'diproses', 'menunggu_diproses', 'revert', 'Undo kirim ke kapal');
                $pr->update(['status' => 'menunggu_diproses']);
            }
        });

        return redirect()->route('purchase-requests.index')
            ->with('success', 'Pengiriman ke kapal berhasil dibatalkan (undo). Stok & qty terkirim sudah dikembalikan seperti semula.');
    }

    // Kembalikan aksi "Approve Konfirmasi Diterima Kapal" kalau salah pencet - PR/PO terkait yang
    // sempat diarsipkan ke Draft dikembalikan lagi ke status berjalan. Dikembalikan ke
    // "menunggu_konfirmasi" (bukan ke "dikirim_ke_kapal") karena Surat Jalan bertanda tangan
    // yang sudah diupload tetap tersimpan sebagai bukti.
    public function revertKonfirmasi(GoodsDelivery $goodsDelivery)
    {
        // Khusus akun approval (DPA/Kapten/Kepala Cabang) & admin - lihat User::canRevertKonfirmasiTerima().
        abort_unless(Auth::user()->canRevertKonfirmasiTerima(), 403);
        abort_unless($goodsDelivery->status === 'selesai', 409, 'Pengiriman ini belum diapprove konfirmasi diterima kapal.');
        abort_if($goodsDelivery->returns()->exists(), 409,
            'Approve konfirmasi tidak bisa dibatalkan karena sudah ada laporan retur untuk pengiriman ini. Selesaikan / batalkan retur-nya dulu.');

        DB::transaction(function () use ($goodsDelivery) {
            StatusLog::catat(GoodsDelivery::class, $goodsDelivery->id, $goodsDelivery->status, 'menunggu_konfirmasi', 'revert', 'Undo approve konfirmasi diterima kapal');

            $goodsDelivery->update(['status' => 'menunggu_konfirmasi', 'diterima_at' => null, 'disetujui_oleh' => null]);

            $po = $goodsDelivery->purchase_order_id ? $goodsDelivery->purchaseOrder()->first() : null;
            if ($po && $po->isDraft()) {
                $po->update(['status' => 'dikirim_ke_kapal', 'draft_at' => null]);
            }

            $pr = $goodsDelivery->purchaseRequest()->first();
            if ($pr && $pr->isDraft()) {
                $pr->update(['status' => 'diproses', 'draft_at' => null]);
            }
        });

        return back()->with('success', 'Approve konfirmasi "Diterima Kapal" dibatalkan (undo). PR/PO terkait dikembalikan ke status berjalan.');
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
        if (!$itemTerkirim) {
            throw ValidationException::withMessages(['goods_delivery_item_id' => 'Barang tidak ditemukan pada surat jalan ini.']);
        }

        // Dikunci per baris barang supaya dua laporan bersamaan tidak sama-sama lolos cek sisa.
        $retur = DB::transaction(function () use ($goodsDelivery, $itemTerkirim, $data, $user) {
            $itemTerkirim = $goodsDelivery->items()->whereKey($itemTerkirim->id)->lockForUpdate()->first();

            $sudahDilaporkan = $goodsDelivery->returns()->where('goods_delivery_item_id', $itemTerkirim->id)->sum('qty_lebih');
            $sisaBolehRetur = max(0, $itemTerkirim->qty - $sudahDilaporkan);

            if ($data['qty_lebih'] > $sisaBolehRetur) {
                throw ValidationException::withMessages([
                    'qty_lebih' => "Qty retur untuk \"{$itemTerkirim->nama_barang}\" tidak boleh melebihi qty yang dikirim ({$itemTerkirim->qty} {$itemTerkirim->satuan}). Sisa yang masih bisa dilaporkan: {$sisaBolehRetur} {$itemTerkirim->satuan}.",
                ]);
            }

            return GoodsReturn::create([
                'goods_delivery_id' => $goodsDelivery->id,
                'goods_delivery_item_id' => $itemTerkirim->id,
                'nama_barang' => $itemTerkirim->nama_barang,
                'satuan' => $itemTerkirim->satuan,
                'qty_lebih' => $data['qty_lebih'],
                'alasan' => $data['alasan'] ?? null,
                'status' => 'menunggu',
                'dilaporkan_oleh' => $user->id,
            ]);
        });

        return back()->with('success', "Retur barang lebih untuk \"{$retur->nama_barang}\" berhasil dilaporkan dan menunggu ditindaklanjuti gudang/admin.");
    }
}
