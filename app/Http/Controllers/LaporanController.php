<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LaporanController extends Controller
{
    // Halaman monitoring: PO Aktif, Purchase Request, dan Draft (arsip PO yang sudah selesai)
    public function index(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $poAktif = PurchaseOrder::with(['vendor', 'purchaseRequest', 'items.vendor'])
            ->aktif()
            ->latest()
            ->paginate(10, ['*'], 'po_page');

        $purchaseRequests = PurchaseRequest::with('user')
            ->aktif()
            ->latest()
            ->paginate(10, ['*'], 'pr_page');

        $draft = PurchaseOrder::with(['vendor', 'purchaseRequest', 'items.vendor'])
            ->draft()
            ->latest('draft_at')
            ->paginate(10, ['*'], 'draft_page');

        $draftPR = PurchaseRequest::with('user')
            ->draft()
            ->latest('draft_at')
            ->paginate(10, ['*'], 'draft_pr_page');

        return view('laporan.index', compact('poAktif', 'purchaseRequests', 'draft', 'draftPR'));
    }
}
