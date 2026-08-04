@extends('layouts.app')
@section('title', 'Dashboard - Dek')

@section('content')
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <h4 class="mb-0">Dashboard Dek Kapal</h4>
    <a href="{{ route('purchase-requests.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Buat Purchase Request</a>
</div>

<div class="d-flex align-items-center gap-2 mb-2">
    <i class="bi fs-5 text-primary"></i>
    <h6 class="mb-0 fw-bold text-uppercase text-primary">Informasi Purchase Request Saya</h6>
</div>
<div class="row mb-4 g-3">
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3">
            <div class="text-muted small">Total PR Saya</div>
            <div class="fs-3 fw-bold">{{ $stats['pr_saya'] }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3" style="border-left-color:#6c757d;">
            <div class="text-muted small">Draft (Belum Diupload)</div>
            <div class="fs-3 fw-bold">{{ $stats['pr_draft'] }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3" style="border-left-color:#6c757d;">
            <div class="text-muted small">Menunggu Diproses</div>
            <div class="fs-3 fw-bold">{{ $stats['pr_menunggu'] }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3" style="border-left-color:#ffc107;">
            <div class="text-muted small">Sedang Diproses</div>
            <div class="fs-3 fw-bold">{{ $stats['pr_diproses'] }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card stat-card p-3" style="border-left-color:#198754;">
            <div class="text-muted small">Selesai</div>
            <div class="fs-3 fw-bold">{{ $stats['pr_selesai'] }}</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header bg-white fw-semibold">Purchase Request Terbaru</div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead class="table-light">
                <tr><th>Kode</th><th>Kapal</th><th>Status</th><th>Tanggal</th><th></th></tr>
            </thead>
            <tbody>
                @forelse($recentPR as $pr)
                <tr>
                    <td>{{ $pr->kode }}</td>
                    <td>{{ $pr->kapal }}</td>
                    <td><span class="badge bg-{{ $pr->statusBadge() }} badge-status">{{ $pr->statusLabel() }}</span></td>
                    <td>{{ $pr->created_at->format('d M Y') }}</td>
                    <td><a href="{{ route('purchase-requests.show', $pr) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada Purchase Request.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
