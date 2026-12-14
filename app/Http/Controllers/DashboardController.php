<?php

namespace App\Http\Controllers;

use App\Models\GoodsDelivery;
use App\Models\GoodsReturn;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Stock;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();

        if ($user->isDek()) {
            $stats = [
                'pr_saya' => PurchaseRequest::where('user_id', $user->id)->count(),
                'pr_draft' => PurchaseRequest::where('user_id', $user->id)->whereNull('submitted_at')->count(),
                'pr_menunggu' => PurchaseRequest::where('user_id', $user->id)->where('status', 'menunggu_diproses')->count(),
                'pr_diproses' => PurchaseRequest::where('user_id', $user->id)->where('status', 'diproses')->count(),
                'pr_selesai' => PurchaseRequest::where('user_id', $user->id)->where('status', 'draft')->count(),
            ];
            $recentPR = PurchaseRequest::where('user_id', $user->id)->aktif()->latest()->take(5)->get();
            return view('dashboard.dek', compact('stats', 'recentPR'));
        }

        // Akun approval (DPA, Kapten, Kepala Cabang): dashboard fokus ke approval PR,
        // info PO cukup ringkas karena bukan tugas utama mereka.
        if ($user->isApprover()) {
            $role = $user->roleApproval();

            $prStats = [
                'pr_menunggu_approval_saya' => PurchaseRequest::bisaDiputuskan()
                    ->whereHas('approvals', fn ($q) => $q->where('role', $role)->where('status', 'menunggu'))
                    ->count(),
                'pr_menunggu' => PurchaseRequest::terkirim()->where('status', 'menunggu_diproses')->count(),
                'pr_diproses' => PurchaseRequest::terkirim()->where('status', 'diproses')->count(),
                'pr_ditolak' => PurchaseRequest::terkirim()->where('status', 'ditolak')->count(),
            ];
            $poStats = [
                'po_berjalan' => PurchaseOrder::aktif()->count(),
                'pengiriman_berjalan' => GoodsDelivery::whereIn('status', ['dikirim_ke_kapal', 'menunggu_konfirmasi'])->count(),
            ];

            $prMenungguApprovalSaya = PurchaseRequest::with('user')->bisaDiputuskan()
                ->whereHas('approvals', fn ($q) => $q->where('role', $role)->where('status', 'menunggu'))
                ->latest()->take(5)->get();
            $recentPR = PurchaseRequest::with('user')->aktif()->terkirim()->latest()->take(5)->get();

            return view('dashboard.approver', compact('prStats', 'poStats', 'prMenungguApprovalSaya', 'recentPR'));
        }

        // admin, logistik, gudang - eksekusi alur PR & PO, jadi dua-duanya relevan
        // dan ditampilkan sebagai dua bagian terpisah supaya lebih rapi.
        $prStats = [
            'pr_menunggu' => PurchaseRequest::terkirim()->where('status', 'menunggu_diproses')->count(),
            'pr_diproses' => PurchaseRequest::terkirim()->where('status', 'diproses')->count(),
            'pr_ditolak' => PurchaseRequest::terkirim()->where('status', 'ditolak')->count(),
            // PR yang sudah disetujui lengkap (3 approval) dan masih ada barang yang belum ditangani = "to-do" gudang.
            'pr_siap_diproses' => PurchaseRequest::terkirim()
                ->whereIn('status', ['menunggu_diproses', 'diproses'])
                ->whereHas('approvals', fn ($q) => $q->where('status', 'disetujui'), '=', 3)
                ->whereHas('items', fn ($q) => $q->whereNull('sumber'))
                ->count(),
        ];
        $poStats = [
            'po_berjalan' => PurchaseOrder::aktif()->count(),
            'pengiriman_berjalan' => GoodsDelivery::whereIn('status', ['dikirim_ke_kapal', 'menunggu_konfirmasi'])->count(),
            'total_item_stok' => Stock::count(),
            'stok_habis' => Stock::where('qty', 0)->count(),
            'retur_menunggu' => GoodsReturn::where('status', 'menunggu')->count(),
        ];
        $recentPR = PurchaseRequest::with('user')->aktif()->terkirim()->latest()->take(5)->get();
        $recentPO = PurchaseOrder::with(['vendor', 'purchaseRequest', 'items.vendor'])->aktif()->latest()->take(5)->get();

        return view('dashboard.staff', compact('prStats', 'poStats', 'recentPR', 'recentPO'));
    }
}
