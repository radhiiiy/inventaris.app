<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequest;
use App\Models\Stock;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseRequestController extends Controller
{
    // Semua role bisa melihat daftar PR (dek hanya melihat miliknya sendiri)
    public function index(Request $request)
    {
        $user = Auth::user();
        $query = PurchaseRequest::with(['user', 'approvals', 'items', 'purchaseOrders.items', 'goodsDeliveries'])->latest();

        if ($user->isDek()) {
            $query->where('user_id', $user->id);
        } else {
            // PR yang masih draft (belum diupload) hanya boleh dilihat oleh pembuatnya sendiri -
            // approval maupun eksekutor gudang (termasuk admin yang bukan pembuatnya) belum boleh melihat.
            $query->where(function ($q) use ($user) {
                $q->terkirim()->orWhere('user_id', $user->id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } elseif (!$user->isDek()) {
            // PR yang sudah diarsipkan (draft) dipindah ke halaman Laporan.
            // Khusus dek: PR miliknya tetap tampil walau sudah draft, supaya tidak "hilang"
            // begitu saja setelah dikonfirmasi sampai di kapal (dek tidak punya akses halaman Laporan).
            $query->aktif();
        }

        // Pencarian berdasarkan nama kapal atau kode PR
        $query->cari($request->q);

        $purchaseRequests = $query->paginate(15)->withQueryString();

        return view('purchase_requests.index', compact('purchaseRequests'));
    }

    // Hanya admin & dek yang boleh membuat PR
    public function create()
    {
        abort_unless(Auth::user()->canCreatePR(), 403, 'Anda tidak memiliki akses untuk membuat Purchase Request.');

        // Nama Barang & Part Number sekarang pakai dropdown search AJAX
        // (lihat BarangSearchController), jadi tidak perlu lagi load semua
        // data barang ke halaman ini.
        $kapalList = $this->daftarKapalDikenal();

        return view('purchase_requests.create', compact('kapalList'));
    }

    // Nama kapal yang sudah pernah dipakai (dari data user dek maupun PR sebelumnya)
    private function daftarKapalDikenal()
    {
        $dariUser = User::where('role', 'dek')->whereNotNull('kapal')->where('kapal', '!=', '')->pluck('kapal');
        $dariPR = PurchaseRequest::whereNotNull('kapal')->where('kapal', '!=', '')->pluck('kapal');

        return $dariUser->merge($dariPR)->unique()->sort()->values();
    }

    // FITUR DRAFT SEBELUM UPLOAD: PR yang baru dibuat TIDAK langsung diupload/terlihat oleh
    // yang mengeksekusi (approval/gudang) - tersimpan dulu sebagai draft formulir yang bisa
    // diedit bebas oleh pembuatnya. Baru terlihat setelah pembuat PR yakin dan menekan "Upload".
    public function store(Request $request)
    {
        abort_unless(Auth::user()->canCreatePR(), 403, 'Anda tidak memiliki akses untuk membuat Purchase Request.');

        $data = $this->validatePrData($request);

        $pr = DB::transaction(function () use ($data) {
            $pr = PurchaseRequest::create([
                'user_id' => Auth::id(),
                'kapal' => $data['kapal'],
                'departemen' => $data['departemen'],
                'keterangan' => $data['keterangan'] ?? null,
                'status' => 'menunggu_diproses',
                'submitted_at' => null, // masih draft, belum diupload
            ]);

            foreach ($data['items'] as $item) {
                $pr->items()->create($item);
            }

            return $pr;
        });

        return redirect()->route('purchase-requests.show', $pr)
            ->with('success', "Purchase Request {$pr->kode} disimpan sebagai draft. Periksa kembali, lalu tekan \"Upload PR\" kalau sudah yakin supaya bisa diproses.");
    }

    // Form edit - hanya bisa diakses selagi PR masih draft (belum diupload), oleh pembuatnya sendiri atau admin.
    public function edit(PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($purchaseRequest->bisaDiedit(), 409, 'PR ini sudah diupload dan tidak bisa diedit lagi.');
        abort_unless($user->isAdmin() || $purchaseRequest->user_id === $user->id, 403);

        $purchaseRequest->load('items');
        $kapalList = $this->daftarKapalDikenal();

        return view('purchase_requests.edit', compact('purchaseRequest', 'kapalList'));
    }

    // Simpan perubahan pada draft PR - tetap berstatus draft (belum diupload) setelah disimpan.
    public function update(Request $request, PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($purchaseRequest->bisaDiedit(), 409, 'PR ini sudah diupload dan tidak bisa diedit lagi.');
        abort_unless($user->isAdmin() || $purchaseRequest->user_id === $user->id, 403);

        $data = $this->validatePrData($request);

        DB::transaction(function () use ($data, $purchaseRequest) {
            $purchaseRequest->update([
                'kapal' => $data['kapal'],
                'departemen' => $data['departemen'],
                'keterangan' => $data['keterangan'] ?? null,
            ]);

            $purchaseRequest->items()->delete();
            foreach ($data['items'] as $item) {
                $purchaseRequest->items()->create($item);
            }
        });

        return redirect()->route('purchase-requests.show', $purchaseRequest)
            ->with('success', "Draft Purchase Request {$purchaseRequest->kode} berhasil diperbarui.");
    }

    // Upload PR: baru setelah ini PR terlihat & bisa diproses oleh approval/eksekutor gudang.
    public function upload(PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($purchaseRequest->bisaDiedit(), 409, 'PR ini sudah diupload sebelumnya.');
        abort_unless($user->isAdmin() || $purchaseRequest->user_id === $user->id, 403);

        $purchaseRequest->update(['submitted_at' => now()]);

        return redirect()->route('purchase-requests.cetak', $purchaseRequest)
            ->with('success', "Purchase Request {$purchaseRequest->kode} berhasil diupload dan sekarang bisa diproses.");
    }

    private function validatePrData(Request $request): array
    {
        $data = $request->validate([
            'kapal' => ['required', 'string', 'max:255'],
            'departemen' => ['required', 'in:dek,mesin'],
            'keterangan' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.nama_barang' => ['required', 'string', 'max:255'],
            'items.*.part_number' => ['nullable', 'string', 'max:100'],
            'items.*.kode_barang_dikapal' => ['nullable', 'string', 'max:100'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.satuan' => ['required', 'string', 'max:50'],
            'items.*.keterangan' => ['nullable', 'string'],
        ]);

        $data['items'] = $this->gabungkanItemKembar($data['items']);

        return $data;
    }

    // Barang yang sama (nama + part number, tanpa peduli huruf besar/kecil) yang terisi lebih dari
    // satu baris digabung jadi satu (qty dijumlahkan). Kalau dibiarkan, penghitungan "sudah terkirim"
    // per barang akan menghitung ganda. Satuan yang berbeda tidak bisa dijumlahkan, jadi ditolak.
    private function gabungkanItemKembar(array $items): array
    {
        $hasil = [];

        foreach ($items as $item) {
            $key = Stock::kunciBarang($item['nama_barang'], $item['part_number'] ?? null);

            if (!isset($hasil[$key])) {
                $hasil[$key] = $item;
                continue;
            }

            if (mb_strtolower(trim($hasil[$key]['satuan'])) !== mb_strtolower(trim($item['satuan']))) {
                throw ValidationException::withMessages([
                    'items' => "Barang \"{$item['nama_barang']}\" diisi lebih dari satu baris dengan satuan berbeda ({$hasil[$key]['satuan']} dan {$item['satuan']}). Samakan satuannya atau gabungkan menjadi satu baris.",
                ]);
            }

            $hasil[$key]['qty'] += $item['qty'];

            $ket = trim((string) ($item['keterangan'] ?? ''));
            if ($ket !== '' && !str_contains((string) ($hasil[$key]['keterangan'] ?? ''), $ket)) {
                $hasil[$key]['keterangan'] = trim(($hasil[$key]['keterangan'] ?? '') . '; ' . $ket, '; ');
            }
            $hasil[$key]['kode_barang_dikapal'] = $hasil[$key]['kode_barang_dikapal'] ?? ($item['kode_barang_dikapal'] ?? null);
        }

        return array_values($hasil);
    }

    public function show(PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_if($user->isDek() && $purchaseRequest->user_id !== $user->id, 403);
        // PR yang masih draft (belum diupload) hanya boleh dilihat pembuatnya sendiri / admin.
        abort_if($purchaseRequest->isBelumDiupload() && !$user->isAdmin() && $purchaseRequest->user_id !== $user->id, 403,
            'PR ini masih draft dan belum diupload oleh pembuatnya.');

        $purchaseRequest->load(['items', 'user', 'approvals', 'purchaseOrders.vendor', 'purchaseOrders.items.vendor', 'purchaseOrders.goodsDeliveries', 'goodsDeliveries.items']);

        // stok tersedia untuk membantu gudang/admin memutuskan cek stok.
        // Kunci pakai nama_barang + part_number karena beberapa item PR bisa punya
        // nama yang sama tapi part number berbeda (part number boleh kosong) - kalau
        // hanya dikunci nama_barang, item tersebut akan salah menampilkan stok satu sama lain.
        $stockMap = Stock::whereIn('nama_barang', $purchaseRequest->items->pluck('nama_barang'))
            ->get()
            ->keyBy(fn ($s) => Stock::kunciBarang($s->nama_barang, $s->part_number));

        return view('purchase_requests.show', compact('purchaseRequest', 'stockMap'));
    }

    // Cetak Surat Permintaan Barang (PR) - dibuka otomatis begitu PR dibuat,
    // dan bisa dibuka kembali kapan saja dari halaman detail.
    public function cetak(PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_if($user->isDek() && $purchaseRequest->user_id !== $user->id, 403);
        abort_if($purchaseRequest->isBelumDiupload() && !$user->isAdmin() && $purchaseRequest->user_id !== $user->id, 403);

        $purchaseRequest->load(['items', 'user']);

        return view('purchase_requests.cetak', compact('purchaseRequest'));
    }

    // Gudang/Admin/Logistik: cek stok lalu putuskan kirim langsung atau buat PO
    // Aksi: kirim item langsung dari stok gudang ke kapal (tanpa PO)
    public function kirimLangsung(Request $request, PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($user->canExecuteWarehouseFlow(), 403);
        abort_unless($purchaseRequest->isFullyApproved(), 403,
            "Barang belum bisa dikirim langsung. Approval PR {$purchaseRequest->kode} belum lengkap ({$purchaseRequest->ringkasanApproval()}: DPA, Kapten, Kepala Cabang).");

        $data = $request->validate([
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['exists:purchase_request_items,id'],
        ]);

        $delivery = DB::transaction(function () use ($data, $purchaseRequest, $user) {
            // Kunci PR dulu supaya dua request bersamaan (klik ganda) berjalan bergantian.
            $pr = PurchaseRequest::whereKey($purchaseRequest->id)->lockForUpdate()->firstOrFail();

            abort_if($pr->isBelumDiupload() || $pr->isDitolak() || $pr->isDraft(), 409,
                'PR ini belum diupload, sudah ditolak, atau sudah diarsipkan sehingga tidak bisa diproses.');

            // Hanya item yang BELUM ditangani (belum dikirim dari stok / belum masuk PO).
            $items = $pr->items()->whereIn('id', $data['item_ids'])->whereNull('sumber')->lockForUpdate()->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'item_ids' => 'Barang yang dipilih sudah diproses sebelumnya (sudah dikirim dari stok atau sudah masuk PO).',
                ]);
            }

            $delivery = $pr->goodsDeliveries()->create([
                'dikirim_oleh' => $user->id,
                'tanggal_kirim' => now()->toDateString(),
                'status' => 'dikirim_ke_kapal',
            ]);

            foreach ($items as $item) {
                $stock = Stock::cari($item->nama_barang, $item->part_number);

                if (!$stock) {
                    throw ValidationException::withMessages([
                        'item_ids' => "Barang \"{$item->nama_barang}\" tidak ada di stok gudang, jadi tidak bisa dikirim langsung. Buat Purchase Order untuk barang ini.",
                    ]);
                }

                // Melempar StokTidakCukupException (ditangkap global) kalau stok kurang -> seluruh transaksi di-rollback.
                $stock->kurangi($item->qty, 'goods_delivery', $delivery->id, 'Kirim langsung ke kapal untuk ' . $pr->kode);

                $delivery->items()->create([
                    'nama_barang' => $item->nama_barang,
                    'part_number' => $item->part_number,
                    'qty' => $item->qty,
                    'satuan' => $item->satuan,
                ]);

                $item->update(['sumber' => 'stok_gudang']);
            }

            if ($pr->status !== 'diproses') {
                StatusLog::catat(PurchaseRequest::class, $pr->id, $pr->status, 'diproses', 'maju', 'Kirim langsung dari stok gudang');
                $pr->update(['status' => 'diproses']);
            }

            return $delivery;
        });

        return redirect()->route('goods-deliveries.cetak', $delivery)
            ->with('success', 'Barang berhasil dikirim langsung ke kapal dari stok gudang.');
    }

    // DPA / Kapten / Kepala Cabang: setujui PR sesuai jatah role mereka.
    // PO baru bisa dibuat dari PR ini setelah KETIGA approval ini "disetujui".
    public function approve(Request $request, PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($user->isApprover(), 403, 'Anda tidak memiliki akses approval.');
        abort_if($purchaseRequest->isBelumDiupload(), 409, 'PR ini masih draft dan belum diupload oleh pembuatnya.');
        abort_if($purchaseRequest->isDitolak(), 409, 'PR ini sudah ditolak dan terkunci, tidak bisa disetujui lagi.');

        $approval = $purchaseRequest->approvalUntukRole($user->roleApproval());
        abort_unless($approval, 404);
        abort_unless($approval->status === 'menunggu', 409, 'Approval ini sudah diputuskan sebelumnya.');

        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:500']]);

        $approval->update([
            'status' => 'disetujui',
            'user_id' => $user->id,
            'catatan' => $data['catatan'] ?? null,
            'diputuskan_at' => now(),
        ]);

        return back()->with('success', "PR {$purchaseRequest->kode} disetujui sebagai {$approval->roleLabel()}.");
    }

    // DPA / Kapten / Kepala Cabang: tolak approval PR.
    // ATURAN BARU: cukup SATU approval saja yang menolak, PR langsung dikunci (nonaktif) -
    // tidak perlu menunggu ketiga-tiganya menolak.
    public function rejectApproval(Request $request, PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($user->isApprover(), 403, 'Anda tidak memiliki akses approval.');
        abort_if($purchaseRequest->isBelumDiupload(), 409, 'PR ini masih draft dan belum diupload oleh pembuatnya.');
        abort_if($purchaseRequest->isDitolak(), 409, 'PR ini sudah ditolak dan terkunci sebelumnya.');

        $approval = $purchaseRequest->approvalUntukRole($user->roleApproval());
        abort_unless($approval, 404);
        abort_unless($approval->status === 'menunggu', 409, 'Approval ini sudah diputuskan sebelumnya.');

        $data = $request->validate(['catatan' => ['required', 'string', 'max:500']]);

        DB::transaction(function () use ($approval, $user, $data, $purchaseRequest) {
            $approval->update([
                'status' => 'ditolak',
                'user_id' => $user->id,
                'catatan' => $data['catatan'],
                'diputuskan_at' => now(),
            ]);

            // Begitu ADA SATU SAJA approval yang menolak (DPA, Kapten, atau Kepala Cabang),
            // PR otomatis langsung dikunci/nonaktif: statusnya jadi "ditolak" sehingga tidak
            // bisa diproses lebih lanjut (kirim langsung / buat PO / dsb) dan hanya bisa dihapus.
            $roleLabel = $approval->roleLabel();
            StatusLog::catat(PurchaseRequest::class, $purchaseRequest->id, $purchaseRequest->status, 'ditolak', 'maju', "Ditolak oleh {$roleLabel} - PR langsung nonaktif");

            $purchaseRequest->update([
                'status' => 'ditolak',
                'alasan_tolak' => "Ditolak oleh {$roleLabel}: {$data['catatan']}",
                'ditolak_oleh' => $user->id,
                'ditolak_at' => now(),
            ]);
        });

        return back()->with('success', "PR {$purchaseRequest->kode} ditolak sebagai {$approval->roleLabel()}. PR langsung dinonaktifkan.");
    }

    // DPA / Kapten / Kepala Cabang: kembalikan keputusan approval jika salah pencet
    public function revertApproval(PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();
        abort_unless($user->isApprover(), 403);

        $approval = $purchaseRequest->approvalUntukRole($user->roleApproval());
        abort_unless($approval, 404);
        abort_unless($approval->status !== 'menunggu', 409, 'Belum ada keputusan untuk dikembalikan.');
        abort_if($purchaseRequest->sudahAdaProses(), 409,
            'Keputusan approval tidak bisa dikembalikan karena PR ini sudah diproses (sudah ada PO atau pengiriman).');

        DB::transaction(function () use ($approval, $purchaseRequest) {
            $approval->update([
                'status' => 'menunggu',
                'user_id' => null,
                'catatan' => null,
                'diputuskan_at' => null,
            ]);

            // PR yang terkunci karena penolakan baru dibuka kembali kalau TIDAK ada lagi approval lain
            // yang menolak (mis. DPA masih menolak walau Kapten membatalkan keputusannya).
            if ($purchaseRequest->isDitolak() && !$purchaseRequest->adaApprovalDitolak()) {
                StatusLog::catat(PurchaseRequest::class, $purchaseRequest->id, $purchaseRequest->status, 'menunggu_diproses', 'revert', 'Undo penolakan approval - PR dibuka kembali');

                $purchaseRequest->update([
                    'status' => 'menunggu_diproses',
                    'alasan_tolak' => null,
                    'ditolak_oleh' => null,
                    'ditolak_at' => null,
                ]);
            }
        });

        return back()->with('success', 'Keputusan approval dikembalikan ke "Menunggu".');
    }

    // Admin/Logistik/Gudang: hapus PR - hanya bisa dilakukan kalau PR ini sudah ditolak oleh
    // SEMUA approval (DPA, Kapten, Kepala Cabang). PR yang masih berjalan/disetujui tidak
    // boleh dihapus, hanya bisa ditolak lewat approval.
    public function destroy(PurchaseRequest $purchaseRequest)
    {
        $user = Auth::user();

        // Draft yang belum diupload boleh dihapus langsung oleh pembuatnya sendiri / admin.
        $bolehHapusDraft = $purchaseRequest->isBelumDiupload() && ($user->isAdmin() || $purchaseRequest->user_id === $user->id);

        if (!$bolehHapusDraft) {
            abort_unless($user->canExecuteWarehouseFlow(), 403);
            abort_unless($purchaseRequest->bisaDihapus(), 409, 'Purchase Request ini hanya bisa dihapus setelah ditolak oleh salah satu approval, atau selagi masih draft (belum diupload).');
        }

        $kode = $purchaseRequest->kode;

        DB::transaction(function () use ($purchaseRequest) {
            $purchaseRequest->items()->delete();
            $purchaseRequest->goodsDeliveries()->delete();
            $purchaseRequest->delete();
        });

        return redirect()->route('purchase-requests.index')
            ->with('success', "Purchase Request {$kode} berhasil dihapus.");
    }
}
