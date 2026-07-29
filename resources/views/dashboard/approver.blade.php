@extends('layouts.app')
@section('title', 'Dashboard Approval')

@section('content')
    <h4 class="mb-4">Dashboard Approval - {{ ucfirst(str_replace('_', ' ', auth()->user()->role)) }}</h4>

    {{-- ===================== BAGIAN 1: PURCHASE REQUEST (fokus utama approval) ===================== --}}
    <div class="d-flex align-items-center gap-2 mb-2">
        <i class="bi fs-5 text-primary"></i>
        <h6 class="mb-0 fw-bold text-uppercase text-primary">Informasi Purchase Request</h6>
    </div>
    <div class="row mb-3 g-3">
        <div class="col-6 col-md-3">
            <a href="{{ route('purchase-requests.index') }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#fd7e14;">
                    <div class="text-muted small">Menunggu Approval Saya</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_menunggu_approval_saya'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="{{ route('purchase-requests.index', ['status' => 'menunggu_diproses']) }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#6c757d;">
                    <div class="text-muted small">PR Menunggu Diproses</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_menunggu'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="{{ route('purchase-requests.index', ['status' => 'diproses']) }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#ffc107;">
                    <div class="text-muted small">PR Sedang Diproses</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_diproses'] }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="{{ route('purchase-requests.index', ['status' => 'ditolak']) }}" class="text-decoration-none text-dark">
                <div class="card stat-card p-3" style="border-left-color:#dc3545;">
                    <div class="text-muted small">PR Ditolak (Terkunci)</div>
                    <div class="fs-3 fw-bold">{{ $prStats['pr_ditolak'] }}</div>
                </div>
            </a>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-white fw-semibold">
            <i class="bi text-warning"></i> PR Menunggu Approval Saya
        </div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light">
                    <tr><th>Kode</th><th>Kapal</th><th>Dibuat Oleh</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($prMenungguApprovalSaya as $pr)
                        <tr>
                            <td>{{ $pr->kode }}</td>
                            <td>{{ $pr->kapal }}</td>
                            <td>{{ $pr->user->name }}</td>
                            <td><span class="badge bg-{{ $pr->statusBadge() }} badge-status">{{ $pr->statusLabel() }}</span></td>
                            <td><a href="{{ route('purchase-requests.show', $pr) }}" class="btn btn-sm btn-primary">Tinjau</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">Tidak ada PR yang menunggu approval Anda.</td></tr>
                    @endforelse
                </tbody>
            </table>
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
                    <tr><th>Kode</th><th>Kapal</th><th>Status</th><th></th></tr>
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

    {{-- ===================== BAGIAN 2: PURCHASE ORDER (ringkas saja) ===================== --}}
    <div class="d-flex align-items-center gap-2 mb-2">
        <i class="bi text-info"></i>
        <h6 class="mb-0 fw-bold text-uppercase text-info">Informasi Purchase Order &amp; Pengiriman</h6>
    </div>
    <div class="row g-3">
        <div class="col-6 col-md-3">
            <div class="card stat-card p-3" style="border-left-color:#0dcaf0;">
                <div class="text-muted small">PO Berjalan</div>
                <div class="fs-3 fw-bold">{{ $poStats['po_berjalan'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card stat-card p-3" style="border-left-color:#0d6efd;">
                <div class="text-muted small">Pengiriman ke Kapal Berjalan</div>
                <div class="fs-3 fw-bold">{{ $poStats['pengiriman_berjalan'] }}</div>
            </div>
        </div>
    </div>
@endsection
