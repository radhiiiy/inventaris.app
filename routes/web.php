<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarangSearchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoodsDeliveryController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\GoodsReturnController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\VendorController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Fallback untuk file di storage (surat jalan, berita acara, dll).
// Normalnya file-file ini dilayani langsung oleh web server lewat symlink
// public/storage -> storage/app/public (dibuat oleh `php artisan storage:link`).
// Tapi kalau symlink itu belum dibuat di server produksi, atau hosting-nya
// (mis. shared hosting/cPanel) tidak mengizinkan symlink karena pembatasan
// open_basedir, request-nya akan jatuh 404 duluan sebelum sempat masuk ke
// Laravel. Route ini jadi jalur cadangan: dia hanya "kena" kalau web server
// tidak berhasil menemukan file fisik lewat symlink tadi, lalu meneruskan
// request ke Laravel - di situ file-nya dibaca & dikirim langsung dari
// storage/app/public tanpa bergantung pada symlink sama sekali.
Route::get('/storage/{path}', function (string $path) {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    abort_unless($disk->exists($path), 404);

    return response($disk->get($path), 200, [
        'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*')->name('storage.fallback');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Dropdown "Nama Barang" dengan fitur search (AJAX) - dipakai di form PR, PO, & Tambah Barang Manual
    Route::get('/barang/search', [BarangSearchController::class, 'search'])->name('barang.search');

    // Purchase Request - semua role bisa lihat (dek hanya miliknya),
    // create dibatasi di dalam controller (admin & dek saja)
    Route::get('/purchase-requests', [PurchaseRequestController::class, 'index'])->name('purchase-requests.index');
    Route::get('/purchase-requests/create', [PurchaseRequestController::class, 'create'])->name('purchase-requests.create');
    Route::post('/purchase-requests', [PurchaseRequestController::class, 'store'])->name('purchase-requests.store');
    Route::get('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->name('purchase-requests.show');
    Route::get('/purchase-requests/{purchaseRequest}/edit', [PurchaseRequestController::class, 'edit'])->name('purchase-requests.edit');
    Route::put('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'update'])->name('purchase-requests.update');
    Route::post('/purchase-requests/{purchaseRequest}/upload', [PurchaseRequestController::class, 'upload'])->name('purchase-requests.upload');
    Route::get('/purchase-requests/{purchaseRequest}/cetak', [PurchaseRequestController::class, 'cetak'])->name('purchase-requests.cetak');
    Route::post('/purchase-requests/{purchaseRequest}/kirim-langsung', [PurchaseRequestController::class, 'kirimLangsung'])->name('purchase-requests.kirim-langsung');
    Route::delete('/purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'destroy'])->name('purchase-requests.destroy');

    // Approval PR: hanya role dpa, kapten, kepala_cabang
    Route::middleware('role:dpa,kapten,kepala_cabang')->group(function () {
        Route::post('/purchase-requests/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])->name('purchase-requests.approve');
        Route::post('/purchase-requests/{purchaseRequest}/reject-approval', [PurchaseRequestController::class, 'rejectApproval'])->name('purchase-requests.reject-approval');
        Route::post('/purchase-requests/{purchaseRequest}/revert-approval', [PurchaseRequestController::class, 'revertApproval'])->name('purchase-requests.revert-approval');
    });

    // Retur (barang lebih): dek melapor, admin/logistik/gudang menindaklanjuti
    Route::post('/goods-deliveries/{goodsDelivery}/lapor-retur', [GoodsDeliveryController::class, 'laporRetur'])->name('goods-deliveries.lapor-retur');
    Route::get('/returns', [GoodsReturnController::class, 'index'])->name('returns.index');

    // FITUR BARU - Langkah 1: pembuat PR (dek, di kapal) & admin upload Surat Jalan yang
    // sudah ditandatangani sebagai bukti barang sampai di kapal.
    Route::middleware('role:admin,dek')->group(function () {
        Route::post('/goods-deliveries/{goodsDelivery}/upload-surat-jalan', [GoodsDeliveryController::class, 'uploadSuratJalan'])->name('goods-deliveries.upload-surat-jalan');
        Route::post('/goods-deliveries/{goodsDelivery}/batal-upload', [GoodsDeliveryController::class, 'batalUpload'])->name('goods-deliveries.batal-upload');
    });
    // FITUR BARU - Langkah 2: akun approval (DPA/Kapten/Kepala Cabang) & admin memeriksa
    // Surat Jalan yang diupload lalu approve konfirmasi "Diterima Kapal".
    Route::middleware('role:admin,dpa,kapten,kepala_cabang')->group(function () {
        Route::post('/goods-deliveries/{goodsDelivery}/approve-konfirmasi', [GoodsDeliveryController::class, 'approveKonfirmasi'])->name('goods-deliveries.approve-konfirmasi');
        Route::post('/goods-deliveries/{goodsDelivery}/revert-konfirmasi', [GoodsDeliveryController::class, 'revertKonfirmasi'])->name('goods-deliveries.revert-konfirmasi');
    });
    // Fitur eksekusi gudang: admin, logistik, gudang (tidak bisa membuat PR, hanya melihat)
    Route::middleware('role:admin,logistik,gudang')->group(function () {

        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::get('/purchase-orders/{purchaseOrder}/cetak', [PurchaseOrderController::class, 'cetak'])->name('purchase-orders.cetak');
        Route::post('/purchase-orders/{purchaseOrder}/update-status', [PurchaseOrderController::class, 'updateStatus'])->name('purchase-orders.update-status');
        Route::post('/purchase-orders/{purchaseOrder}/revert-status', [PurchaseOrderController::class, 'revertStatus'])->name('purchase-orders.revert-status');
        Route::post('/purchase-orders/{purchaseOrder}/items/{item}/vendor', [PurchaseOrderController::class, 'updateItemVendor'])->name('purchase-orders.items.update-vendor');
        Route::post('/purchase-orders/{purchaseOrder}/items/{item}/harga', [PurchaseOrderController::class, 'updateItemHarga'])->name('purchase-orders.items.update-harga');

        Route::get('/purchase-orders/{purchaseOrder}/barang-masuk', [GoodsReceiptController::class, 'create'])->name('goods-receipts.create');
        Route::post('/purchase-orders/{purchaseOrder}/barang-masuk', [GoodsReceiptController::class, 'store'])->name('goods-receipts.store');

        // Kirim ke Kapal: pilih barang & qty (boleh sebagian/parsial, sisanya menyusul)
        Route::get('/purchase-orders/{purchaseOrder}/kirim-ke-kapal', [GoodsDeliveryController::class, 'create'])->name('goods-deliveries.create');
        Route::post('/purchase-orders/{purchaseOrder}/kirim-ke-kapal', [GoodsDeliveryController::class, 'store'])->name('goods-deliveries.store');
        Route::post('/goods-deliveries/{goodsDelivery}/revert-kirim', [GoodsDeliveryController::class, 'revertKirim'])->name('goods-deliveries.revert-kirim');
        Route::get('/goods-deliveries/{goodsDelivery}/cetak', [GoodsDeliveryController::class, 'cetak'])->name('goods-deliveries.cetak');

        // Tindak lanjut retur (barang lebih) - satu langkah konfirmasi
        Route::post('/returns/{goodsReturn}/konfirmasi', [GoodsReturnController::class, 'konfirmasi'])->name('returns.konfirmasi');
        Route::post('/returns/{goodsReturn}/revert', [GoodsReturnController::class, 'revert'])->name('returns.revert');

        Route::get('/stocks', [StockController::class, 'index'])->name('stocks.index');
        Route::get('/stocks/create', [StockController::class, 'create'])->name('stocks.create');
        Route::post('/stocks', [StockController::class, 'store'])->name('stocks.store');
        Route::get('/stocks/export', [StockController::class, 'export'])->name('stocks.export');
        Route::get('/stocks/{stock}', [StockController::class, 'show'])->name('stocks.show');
        Route::patch('/stocks/{stock}', [StockController::class, 'update'])->name('stocks.update');

        Route::get('/vendors', [VendorController::class, 'index'])->name('vendors.index');
        Route::post('/vendors', [VendorController::class, 'store'])->name('vendors.store');
        Route::patch('/vendors/{vendor}', [VendorController::class, 'update'])->name('vendors.update');

        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    });
});
