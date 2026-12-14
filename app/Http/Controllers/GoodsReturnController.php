<?php

namespace App\Http\Controllers;

use App\Models\GoodsReturn;
use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\StokTidakCukupException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsReturnController extends Controller
{
    // Daftar retur. Dek & Admin melihat retur yang mereka laporkan sendiri (dek) atau semua (admin).
    // Logistik & Gudang melihat semua retur untuk ditindaklanjuti.
    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->canReportReturn() || $user->canProcessReturn(), 403);

        $query = GoodsReturn::with(['goodsDelivery.purchaseRequest', 'pelapor', 'penindak'])->latest();

        if ($user->isDek()) {
            $query->whereHas('goodsDelivery', fn ($q) => $q->whereIn('purchase_request_id', function ($sub) use ($user) {
                $sub->select('id')->from('purchase_requests')->where('user_id', $user->id);
            }));
        }

        // Default: hanya tampilkan retur yang masih "menunggu" ditindaklanjuti, supaya retur
        // yang sudah dikonfirmasi (stok sudah masuk) otomatis "hilang" dari daftar kerja utama.
        // Riwayat retur yang sudah selesai tetap bisa dilihat lewat filter status.
        $status = $request->get('status', 'menunggu');
        if ($status !== 'semua') {
            $query->where('status', $status);
        }

        $returns = $query->paginate(15)->withQueryString();

        return view('goods_returns.index', compact('returns'));
    }

    // Admin/Logistik/Gudang: konfirmasi retur dalam SATU langkah - stok gudang otomatis
    // bertambah dan retur langsung ditandai selesai (hilang dari daftar kerja "Menunggu").
    public function konfirmasi(Request $request, GoodsReturn $goodsReturn)
    {
        $user = Auth::user();
        abort_unless($user->canProcessReturn(), 403);
        abort_unless($goodsReturn->status === 'menunggu', 409, 'Retur ini sudah ditindaklanjuti.');

        $data = $request->validate(['catatan_tindak_lanjut' => ['nullable', 'string', 'max:500']]);

        DB::transaction(function () use ($goodsReturn, $user, $data) {
            // Kunci & cek ulang status supaya klik ganda tidak menambah stok dua kali.
            $goodsReturn = GoodsReturn::whereKey($goodsReturn->id)->lockForUpdate()->firstOrFail();
            abort_unless($goodsReturn->status === 'menunggu', 409, 'Retur ini sudah ditindaklanjuti.');

            // Ambil part number dari baris surat jalan terkait (kalau ada) supaya retur
            // masuk ke baris stok yang tepat - bukan tertumpuk ke barang lain yang
            // kebetulan namanya sama tapi part number-nya beda.
            $partNumber = optional($goodsReturn->goodsDeliveryItem)->part_number;

            $stock = Stock::firstOrCreate(
                ['nama_barang' => $goodsReturn->nama_barang, 'part_number' => Stock::normalizePartNumber($partNumber)],
                ['satuan' => $goodsReturn->satuan, 'qty' => 0]
            );
            $stock->tambah($goodsReturn->qty_lebih, 'goods_return', $goodsReturn->id,
                'Retur barang lebih dari surat jalan ' . $goodsReturn->goodsDelivery->kode);

            $goodsReturn->update([
                'status' => 'selesai',
                'ditindak_oleh' => $user->id,
                'catatan_tindak_lanjut' => $data['catatan_tindak_lanjut'] ?? $goodsReturn->catatan_tindak_lanjut,
                'selesai_at' => now(),
            ]);
        });

        return back()->with('success', "Retur \"{$goodsReturn->nama_barang}\" dikonfirmasi. Stok gudang otomatis bertambah {$goodsReturn->qty_lebih} {$goodsReturn->satuan}.");
    }

    // Kembalikan retur yang sudah dikonfirmasi ke status "menunggu" jika salah pencet -
    // stok gudang yang tadi otomatis ditambah dikembalikan (undo).
    public function revert(GoodsReturn $goodsReturn)
    {
        $user = Auth::user();
        abort_unless($user->canProcessReturn(), 403);
        abort_unless($goodsReturn->status === 'selesai', 409, 'Retur ini masih berstatus menunggu.');

        DB::transaction(function () use ($goodsReturn) {
            $goodsReturn = GoodsReturn::whereKey($goodsReturn->id)->lockForUpdate()->firstOrFail();
            abort_unless($goodsReturn->status === 'selesai', 409, 'Retur ini masih berstatus menunggu.');

            $partNumber = optional($goodsReturn->goodsDeliveryItem)->part_number;
            $stock = Stock::cari($goodsReturn->nama_barang, $partNumber);

            if (!$stock) {
                throw ValidationException::withMessages(['retur' => "Stok \"{$goodsReturn->nama_barang}\" tidak ditemukan, konfirmasi retur tidak bisa dibatalkan."]);
            }

            try {
                $stock->kurangi($goodsReturn->qty_lebih, 'goods_return_revert', $goodsReturn->id,
                    'Undo konfirmasi retur ' . $goodsReturn->nama_barang);
            } catch (StokTidakCukupException $e) {
                throw ValidationException::withMessages([
                    'retur' => "Konfirmasi retur tidak bisa dibatalkan: barang hasil retur ini sudah terpakai (stok \"{$goodsReturn->nama_barang}\" tersisa {$e->tersedia}, perlu {$e->dibutuhkan}).",
                ]);
            }

            $goodsReturn->update([
                'status' => 'menunggu',
                'ditindak_oleh' => null,
                'selesai_at' => null,
            ]);
        });

        return back()->with('success', "Retur \"{$goodsReturn->nama_barang}\" dikembalikan ke status Menunggu. Stok gudang otomatis dikurangi kembali.");
    }
}
