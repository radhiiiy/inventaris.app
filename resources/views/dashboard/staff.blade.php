@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    <h4 class="mb-4">Dashboard {{ auth()->user()->roleLabel() }}</h4>

    {{-- Ringkasan "perlu tindakan" supaya user langsung tahu apa yang harus dikerjakan --}}
    @if($prStats['pr_siap_diproses'] > 0 || $poStats['retur_menunggu'] > 0 || $poStats['stok_habis'] > 0)
    <div class="alert alert-light border d-flex flex-wrap gap-3 align-items-center mb-4">
        <strong><i class="bi bi-lightning-charge text-warning"></i> Perlu tindakan:</strong>
        @if($prStats['pr_siap_diproses'] > 0)
            <a href="{{ route('purchase-requests.index', ['status' => 'menunggu_diproses']) }}" class="text-decoration-none">
                <span class="badge bg-success">{{ $prStats['pr_siap_diproses'] }}</span> PR sudah disetujui lengkap &amp; siap diproses
            </a>
        @endif
        @if($poStats['retur_menunggu'] > 0)
            <a href="{{ route('returns.index') }}" class="text-decoration-none">
                <span class="badge bg-danger">{{ $poStats['retur_menunggu'] }}</span> retur menunggu tindak lanjut
            </a>
        @endif
        @if($poStats['stok_habis'] > 0)
            <a href="{{ route('stocks.index', ['stok' => 'habis']) }}" class="text-decoration-none">
                <span class="badge bg-secondary">{{ $poStats['stok_habis'] }}</span> barang stok habis
            </a>
        @endif
    </div>
    @endif

    {{-- ===================== BAGIAN 1: PURCHASE REQUEST ===================== --}}
    <div class="d-flex align-items-center gap-2 mb-2">
        <i class="bi bi-journal-text fs-5 text-primary"></i>
        <h6 class="mb-0 fw-bold text-uppercase text-primary">Informasi Purchase Request</h6>
    </div>
    <div class="row mb-3 g-3">
        <div class="col-6 col-md-4">
            <a href="{{ route('purchase-requests.index', ['status' => 'menunggu_diproses']) }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#6c757d;">
                    <div class="text-muted small">PR Menunggu Diproses</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_menunggu'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-4">
            <a href="{{ route('purchase-requests.index', ['status' => 'diproses']) }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#ffc107;">
                    <div class="text-muted small">PR Sedang Diproses</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_diproses'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-4">
            <a href="{{ route('purchase-requests.index', ['status' => 'ditolak']) }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#dc3545;">
                    <div class="text-muted small">PR Ditolak (Terkunci)</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_ditolak'] }}</div>
                </div>
            </a>
        </div>
    </div>
    <div class="card mb-4">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between">
            Purchase Request Terbaru
            <a href="{{ route('purchase-requests.index') }}" class="small">Lihat semua</a>
        </div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Kode</th>
                        <th>Kapal</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentPR as $pr)
                        <tr>
                            <td>{{ $pr->kode }}</td>
                            <td>{{ $pr->kapal }}</td>
                            <td><span class="badge bg-{{ $pr->statusBadge() }} badge-status">{{ $pr->statusLabel() }}</span></td>
                            <td><a href="{{ route('purchase-requests.show', $pr) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">Belum ada PR.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ===================== BAGIAN 2: PURCHASE ORDER & PENGIRIMAN ===================== --}}
    <div class="d-flex align-items-center gap-2 mb-2">
        <i class="bi bi-truck fs-5 text-info"></i>
        <h6 class="mb-0 fw-bold text-uppercase text-info">Informasi Purchase Order &amp; Pengiriman</h6>
    </div>
    <div class="row mb-3 g-3">
        <div class="col-6 col-md-4">
            <a href="{{ route('purchase-orders.index') }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#0dcaf0;">
                    <div class="text-muted small">PO Berjalan</div>
                    <div class="fs-3 fw-bold">{{ $poStats['po_berjalan'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-4">
            <a href="{{ route('purchase-orders.index') }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#0d6efd;">
                    <div class="text-muted small">Pengiriman ke Kapal Berjalan</div>
                    <div class="fs-3 fw-bold">{{ $poStats['pengiriman_berjalan'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-4">
            <a href="{{ route('stocks.index') }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#198754;">
                    <div class="text-muted small">Total Item Stok Gudang</div>
                    <div class="fs-3 fw-bold">{{ $poStats['total_item_stok'] }}</div>
                </div>
            </a>
        </div>
    </div>
    <div class="card">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between">
            Purchase Order Terbaru
            <a href="{{ route('purchase-orders.index') }}" class="small">Lihat semua</a>
        </div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Kode</th>
                        <th>Vendor</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentPO as $po)
                        <tr>
                            <td>{{ $po->kode }}</td>
                            <td>{{ $po->vendorNames() }}</td>
                            <td><span class="badge bg-{{ $po->statusBadge() }} badge-status">{{ $po->statusLabel() }}</span></td>
                            <td><a href="{{ route('purchase-orders.show', $po) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">Belum ada PO.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
