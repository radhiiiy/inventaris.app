<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LaporanController extends Controller
{
    // Halaman monitoring: PO Aktif, Purchase Request, dan Draft (arsip PO/PR yang sudah selesai).
    // Bisa dipersempit dengan rentang tanggal (dari/sampai). Tiap daftar punya paginator sendiri;
    // fragment (#...) dipakai supaya setelah pindah halaman, tab yang sedang dibuka tetap aktif.
    public function index(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $filter = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $dari = $filter['dari'] ?? null;
        $sampai = $filter['sampai'] ?? null;

        $rentang = function ($query, string $kolom) use ($dari, $sampai) {
            if ($dari) {
                $query->whereDate($kolom, '>=', $dari);
            }
            if ($sampai) {
                $query->whereDate($kolom, '<=', $sampai);
            }

            return $query;
        };

        $poAktif = $rentang(PurchaseOrder::with(['vendor', 'purchaseRequest', 'items.vendor'])->aktif(), 'created_at')
            ->latest()
            ->paginate(10, ['*'], 'po_page')->withQueryString()->fragment('po-pane');

        // Hanya PR yang sudah diupload: draft milik orang lain belum boleh terlihat.
        $purchaseRequests = $rentang(PurchaseRequest::with(['user', 'approvals', 'items', 'purchaseOrders.items'])->aktif()->terkirim(), 'created_at')
            ->latest()
            ->paginate(10, ['*'], 'pr_page')->withQueryString()->fragment('pr-pane');

        $draft = $rentang(PurchaseOrder::with(['vendor', 'purchaseRequest', 'items.vendor'])->draft(), 'draft_at')
            ->latest('draft_at')
            ->paginate(10, ['*'], 'draft_page')->withQueryString()->fragment('draft-pane');

        $draftPR = $rentang(PurchaseRequest::with('user')->draft(), 'draft_at')
            ->latest('draft_at')
            ->paginate(10, ['*'], 'draft_pr_page')->withQueryString()->fragment('draft-pane');

        return view('laporan.index', compact('poAktif', 'purchaseRequests', 'draft', 'draftPR', 'dari', 'sampai'));
    }
}
