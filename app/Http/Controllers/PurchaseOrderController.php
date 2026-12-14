<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\Stock;
use App\Models\StatusLog;
use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderController extends Controller
{
    // admin, logistik, gudang bisa melihat semua PO. dek tidak bisa akses.
    public function index(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $query = PurchaseOrder::with(['vendor', 'purchaseRequest', 'items.vendor', 'goodsDeliveries'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } else {
            // PO yang sudah selesai (draft) diarsipkan & dipindah ke halaman Laporan
            $query->aktif();
        }

        // Pencarian berdasarkan nama vendor (vendor utama PO maupun vendor per item)
        if ($request->filled('q')) {
            $keyword = $request->q;
            $query->where(function ($q) use ($keyword) {
                $q->where('kode', 'like', "%{$keyword}%")
                    ->orWhereHas('vendor', fn ($v) => $v->where('nama', 'like', "%{$keyword}%"))
                    ->orWhereHas('items.vendor', fn ($v) => $v->where('nama', 'like', "%{$keyword}%"));
            });
        }

        $purchaseOrders = $query->paginate(15)->withQueryString();

        return view('purchase_orders.index', compact('purchaseOrders'));
    }

    // Buat PO dari sebuah PR ketika stok tidak tersedia (admin, logistik, gudang)
    public function create(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $purchaseRequest = null;
        if ($request->filled('purchase_request_id')) {
            $purchaseRequest = PurchaseRequest::with(['items', 'approvals'])->findOrFail($request->purchase_request_id);
        }

        if ($purchaseRequest && !$purchaseRequest->isFullyApproved()) {
            abort(403, "PR {$purchaseRequest->kode} belum bisa dibuatkan PO. Approval belum lengkap ({$purchaseRequest->ringkasanApproval()}: DPA, Kapten, Kepala Cabang).");
        }

        if ($purchaseRequest && !$purchaseRequest->bisaDiproses()) {
            return redirect()->route('purchase-requests.show', $purchaseRequest)
                ->with('error', "PR {$purchaseRequest->kode} tidak punya barang yang perlu dipesan lagi (semua sudah dikirim dari stok / sudah masuk PO), atau PR ini sudah ditolak / diarsipkan.");
        }

        $vendors = Vendor::orderBy('nama')->get();
        // Hanya PR yang sudah disetujui LENGKAP (DPA + Kapten + Kepala Cabang) dan masih punya barang
        // yang belum ditangani yang boleh dibuatkan PO. PR "diproses" ikut tampil supaya sisa barang
        // (yang tidak ada di stok) dari PR campuran tetap bisa dipesan.
        $purchaseRequests = PurchaseRequest::terkirim()
            ->whereIn('status', ['menunggu_diproses', 'diproses'])
            ->with(['approvals', 'items'])
            ->latest()
            ->get()
            ->filter(fn ($pr) => $pr->isFullyApproved() && $pr->bisaDiproses())
            ->values();

        // jika dibuka tanpa PR, defaultnya adalah PO Langsung (tanpa PR)
        $mode = $purchaseRequest ? 'pr' : 'langsung';

        return view('purchase_orders.create', compact('purchaseRequest', 'vendors', 'purchaseRequests', 'mode'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $data = $request->validate([
            'asal_po' => ['required', 'in:pr,langsung'],
            'purchase_request_id' => ['nullable', 'required_if:asal_po,pr', 'exists:purchase_requests,id'],
            'catatan' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.vendor' => ['nullable', 'string', 'max:255'],
            'items.*.nama_barang' => ['required', 'string', 'max:255'],
            'items.*.part_number' => ['nullable', 'string', 'max:100'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.satuan' => ['required', 'string', 'max:50'],
            'items.*.harga_satuan' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        // PO Langsung (tanpa PR) dipakai untuk mengisi stok gudang saja, bukan pesanan dek/kapal
        $purchaseRequestId = $data['asal_po'] === 'pr' ? $data['purchase_request_id'] : null;

        if ($purchaseRequestId) {
            $prUntukDicek = PurchaseRequest::with('approvals')->findOrFail($purchaseRequestId);
            abort_unless($prUntukDicek->isFullyApproved(), 403,
                "PO tidak bisa dibuat. PR {$prUntukDicek->kode} belum disetujui lengkap oleh DPA, Kapten, dan Kepala Cabang ({$prUntukDicek->ringkasanApproval()}).");
        }

        // FITUR BARU: kalau item yang diinput berasal dari vendor yang berbeda-beda, PO otomatis
        // DIPISAH menjadi beberapa dokumen/surat PO terpisah - satu surat PO per vendor (barang
        // yang belum ditentukan vendornya/pending juga dikelompokkan jadi satu PO Pending tersendiri).
        $pos = DB::transaction(function () use ($data, $purchaseRequestId) {
            // Untuk PO dari PR: kunci PR dulu supaya klik ganda / dua orang bersamaan tidak membuat PO kembar,
            // dan pastikan PR masih punya barang yang belum ditangani.
            $pr = null;
            if ($purchaseRequestId) {
                $pr = PurchaseRequest::with(['items', 'approvals'])->whereKey($purchaseRequestId)->lockForUpdate()->firstOrFail();

                if (!$pr->bisaDiproses()) {
                    throw ValidationException::withMessages([
                        'purchase_request_id' => "PR {$pr->kode} sudah tidak punya barang yang perlu dipesan (sudah masuk PO / sudah dikirim dari stok), atau sudah ditolak / diarsipkan.",
                    ]);
                }
            }

            // Vendor boleh diketik bebas (kalau belum ada di daftar, otomatis dibuatkan vendor baru).
            // Vendor juga boleh dikosongkan dulu -> item berstatus "Pending Vendor" dan bisa dilengkapi kemudian.
            // Nama vendor dibandingkan tanpa peduli huruf besar/kecil & spasi ("PT Abadi" = "pt abadi ").
            $resolveVendor = function (?string $nama) {
                $nama = trim((string) $nama);

                return $nama === '' ? null : Vendor::firstOrCreate(['nama' => $nama])->id;
            };

            // Kelompokkan item per vendor (item tanpa vendor masuk grup "" / pending).
            $grup = collect($data['items'])->groupBy(fn ($item) => mb_strtolower(trim((string) ($item['vendor'] ?? ''))));

            $pos = collect();

            foreach ($grup as $itemsVendorIni) {
                $vendorId = $resolveVendor($itemsVendorIni->first()['vendor'] ?? null);

                $po = PurchaseOrder::create([
                    'purchase_request_id' => $purchaseRequestId,
                    'vendor_id' => $vendorId,
                    'dibuat_oleh' => Auth::id(),
                    'status' => 'dibuat',
                    'catatan' => $data['catatan'] ?? null,
                ]);

                foreach ($itemsVendorIni as $item) {
                    $po->items()->create([
                        'vendor_id' => $vendorId,
                        'nama_barang' => $item['nama_barang'],
                        'part_number' => $item['part_number'] ?? null,
                        'qty' => $item['qty'],
                        'satuan' => $item['satuan'],
                        'harga_satuan' => $item['harga_satuan'] ?? 0,
                        'keterangan' => $item['keterangan'] ?? null,
                    ]);
                }

                $pos->push($po);
            }

            if ($pr) {
                if ($pr->status !== 'diproses') {
                    StatusLog::catat(PurchaseRequest::class, $pr->id, $pr->status, 'diproses', 'maju', 'Purchase Order dibuat');
                    $pr->update(['status' => 'diproses']);
                }

                // Tandai item PR yang sudah masuk PO. Dicocokkan pakai nama_barang + part_number -
                // beberapa item PR bisa punya nama yang sama dengan part number berbeda.
                $prItems = $pr->items->keyBy(fn ($i) => Stock::kunciBarang($i->nama_barang, $i->part_number));
                foreach ($data['items'] as $item) {
                    $prItem = $prItems->get(Stock::kunciBarang($item['nama_barang'], $item['part_number'] ?? null));
                    if ($prItem && is_null($prItem->sumber)) {
                        $prItem->update(['sumber' => 'purchase_order']);
                    }
                }
            }

            return $pos;
        });

        if ($pos->count() > 1) {
            $daftarKode = $pos->map(fn ($po) => $po->kode . ' (' . ($po->vendor->nama ?? 'Pending Vendor') . ')')->implode(', ');
            return redirect()->route('purchase-orders.show', $pos->first())
                ->with('success', "Vendor berbeda-beda terdeteksi, {$pos->count()} Purchase Order terpisah berhasil dibuat: {$daftarKode}. Cetak masing-masing dari halaman detailnya.");
        }

        $po = $pos->first();
        $pesan = $purchaseRequestId
            ? "Purchase Order {$po->kode} berhasil dibuat dan dikirim ke vendor."
            : "Purchase Order Langsung {$po->kode} berhasil dibuat (tanpa PR, untuk mengisi stok gudang).";

        return redirect()->route('purchase-orders.cetak', $po)->with('success', $pesan);
    }

    // Lengkapi vendor untuk item yang tadinya masih pending (belum ada vendor).
    // Vendor boleh diketik bebas; kalau namanya belum ada di daftar, otomatis dibuatkan vendor baru.
    public function updateItemVendor(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_unless($item->purchase_order_id === $purchaseOrder->id, 404);
        abort_unless($item->isPendingVendor(), 409, 'Vendor barang ini sudah ditentukan sebelumnya.');

        $data = $request->validate([
            'vendor' => ['required', 'string', 'max:255'],
        ]);

        $vendor = Vendor::firstOrCreate(['nama' => trim($data['vendor'])]);
        $item->update(['vendor_id' => $vendor->id]);

        // vendor utama PO diisi kalau sebelumnya masih kosong (semua item tadinya pending)
        if (!$purchaseOrder->vendor_id) {
            $purchaseOrder->update(['vendor_id' => $vendor->id]);
        }

        // BARU: barang menyusul - kalau alur PO sudah berjalan (bukan masih di langkah 1 "PO Dibuat"),
        // begitu ada barang pending yang baru saja ditentukan vendornya, progress bar 1-2-3-4-5 pada
        // halaman detail PO ini diulang lagi dari awal ("PO Dibuat"). Ini supaya batch barang menyusul
        // tersebut kembali melalui alur vendor (Diterima Vendor -> Diproses Vendor -> Dikirim ke Gudang)
        // sebelum bisa diterima gudang & dikirim ke kapal, sama seperti barang yang lain di awal.
        // Barang lain yang sudah lebih dulu diterima/terkirim TIDAK terpengaruh (progress qty per-item
        // tetap tersimpan di masing-masing item), hanya progress bar 1-5 di level PO yang diulang.
        $prosesDiulang = !in_array($purchaseOrder->status, ['dibuat', 'draft'], true);
        if ($prosesDiulang) {
            StatusLog::catat(PurchaseOrder::class, $purchaseOrder->id, $purchaseOrder->status, 'dibuat', 'revert', "Barang menyusul: vendor \"{$item->nama_barang}\" ditentukan, alur PO diulang");
            $purchaseOrder->update(['status' => 'dibuat']);
        }

        $pesan = "Vendor untuk barang \"{$item->nama_barang}\" berhasil ditentukan: {$vendor->nama}.";
        if ($prosesDiulang) {
            $pesan .= ' Karena barang ini menyusul, alur proses PO (langkah 1-5) diulang lagi dari awal untuk memproses barang tersebut.';
        }

        return back()->with('success', $pesan);
    }

    // FITUR BARU: harga satuan PO bisa diedit kapan saja (harga sewaktu-waktu bisa berubah),
    // lalu PO bisa dicetak ulang (reprint) dengan harga terbaru lewat tombol "Cetak PO" yang sudah ada.
    public function updateItemHarga(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $item)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        abort_unless($item->purchase_order_id === $purchaseOrder->id, 404);

        $data = $request->validate([
            'harga_satuan' => ['required', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $item->update(['harga_satuan' => $data['harga_satuan']]);

        return back()->with('success', "Harga satuan \"{$item->nama_barang}\" berhasil diperbarui menjadi Rp " . number_format($data['harga_satuan'], 0, ',', '.') . '. Silakan cetak ulang PO kalau perlu.');
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $purchaseOrder->load(['items.vendor', 'vendor', 'purchaseRequest', 'pembuat', 'goodsReceipts.items', 'goodsDeliveries']);
        $vendorNames = Vendor::orderBy('nama')->pluck('nama');

        return view('purchase_orders.show', compact('purchaseOrder', 'vendorNames'));
    }

    // Cetak Surat Purchase Order - dibuka otomatis begitu PO dibuat,
    // dan bisa dibuka kembali kapan saja dari halaman detail.
    // Hanya barang yang SUDAH ada vendornya yang dicetak (lihat resources/views/purchase_orders/cetak.blade.php).
    // Kalau semua barang di PO ini masih pending vendor, belum ada yang bisa dicetak/dikirim ke vendor manapun.
    //
    // BARU: barang menyusul (baru saja diisi vendornya) yang dicetak ulang HANYA menampilkan batch baru
    // itu saja - barang yang sudah pernah tercetak di dokumen sebelumnya TIDAK ikut tampil lagi, supaya
    // tidak terkirim ulang ke vendor yang PO-nya sudah lebih dulu diterima. Kalau tidak ada batch baru
    // (semua barang yang sudah bervendor memang sudah pernah tercetak sebelumnya), halaman ini berfungsi
    // sebagai reprint biasa yang menampilkan seluruh dokumen yang sudah ada.
    public function cetak(PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $purchaseOrder->load(['items.vendor', 'vendor', 'purchaseRequest', 'pembuat']);

        $itemsSudahAdaVendor = $purchaseOrder->itemsSudahAdaVendor();

        if ($itemsSudahAdaVendor->isEmpty()) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', 'PO ini belum bisa dicetak karena semua barangnya masih menunggu vendor. Tentukan vendor untuk minimal satu barang terlebih dahulu.');
        }

        $itemsBaru = $itemsSudahAdaVendor->filter(fn ($item) => !$item->sudahDicetak())->values();
        $itemsBatchLama = $itemsSudahAdaVendor->filter(fn ($item) => $item->sudahDicetak())->values();

        if ($itemsBaru->isNotEmpty()) {
            // Ada barang (batch baru / menyusul) yang belum pernah tercetak - tandai tercetak sekarang
            // dan hanya batch baru ini yang ditampilkan di dokumen, batch lama tidak ikut lagi.
            PurchaseOrderItem::whereIn('id', $itemsBaru->pluck('id'))->update(['dicetak_at' => now()]);
            $itemsDicetak = $itemsBaru;
        } else {
            // Tidak ada batch baru - ini reprint biasa, tampilkan seluruh dokumen yang sudah ada.
            $itemsDicetak = $itemsSudahAdaVendor;
            $itemsBatchLama = collect();
        }

        return view('purchase_orders.cetak', compact('purchaseOrder', 'itemsDicetak', 'itemsBatchLama'));
    }

    // Update status PO selangkah maju: diterima_vendor -> diproses_vendor -> dikirim_ke_gudang
    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $next = PurchaseOrder::nextStatus($purchaseOrder->status);

        if (!$next) {
            return back()->with('error', 'Status PO ini tidak dapat diperbarui secara manual di sini.');
        }

        // PO yang semua barangnya belum punya vendor belum bisa diproses ke tahap berikutnya.
        if ($purchaseOrder->itemsSudahAdaVendor()->isEmpty()) {
            return back()->with('error', 'Tentukan vendor untuk minimal satu barang dulu sebelum status PO diperbarui.');
        }

        StatusLog::catat(PurchaseOrder::class, $purchaseOrder->id, $purchaseOrder->status, $next, 'maju');
        $purchaseOrder->update(['status' => $next]);

        return back()->with('success', "Status PO diperbarui menjadi: {$purchaseOrder->statusLabel()}. Kalau ini salah pencet, gunakan tombol \"Kembalikan Status\".");
    }

    // Kembalikan status PO ke langkah sebelumnya kalau tombol "Update Status" salah dipencet.
    // Tidak bisa dipakai kalau sudah ada barang yang diterima gudang untuk PO ini (demi konsistensi data).
    public function revertStatus(PurchaseOrder $purchaseOrder)
    {
        abort_unless(Auth::user()->canRevertStatus(), 403);
        abort_unless($purchaseOrder->bisaDiRevertStatus(), 409,
            'Status PO ini tidak bisa dikembalikan (mungkin sudah ada barang yang diterima gudang).');

        $previous = PurchaseOrder::previousStatus($purchaseOrder->status);

        StatusLog::catat(PurchaseOrder::class, $purchaseOrder->id, $purchaseOrder->status, $previous, 'revert');
        $purchaseOrder->update(['status' => $previous]);

        return back()->with('success', "Status PO dikembalikan ke: {$purchaseOrder->statusLabel()}");
    }
}
