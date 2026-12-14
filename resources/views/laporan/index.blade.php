@extends('layouts.app')
@section('title', 'Laporan')

@section('content')
<h4 class="mb-1">Laporan</h4>
<p class="text-muted mb-4">Monitoring Purchase Order &amp; Purchase Request yang masih berjalan, serta Draft (PO/PR yang sudah selesai / diarsipkan).</p>

<form method="GET" class="card card-body py-2 mb-3">
    <div class="row g-2 align-items-end">
        <div class="col-auto">
            <label class="form-label small mb-0">Dari tanggal</label>
            <input type="date" name="dari" value="{{ $dari }}" class="form-control form-control-sm">
        </div>
        <div class="col-auto">
            <label class="form-label small mb-0">Sampai tanggal</label>
            <input type="date" name="sampai" value="{{ $sampai }}" class="form-control form-control-sm">
        </div>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-funnel"></i> Terapkan</button>
            @if($dari || $sampai)<a href="{{ route('laporan.index') }}" class="btn btn-sm btn-link">Reset</a>@endif
        </div>
        @error('sampai')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
    </div>
</form>

<ul class="nav nav-tabs mb-3" id="laporanTab" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="po-tab" data-bs-toggle="tab" data-bs-target="#po-pane" type="button" role="tab">
            PO Aktif <span class="badge bg-primary ms-1">{{ $poAktif->total() }}</span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="pr-tab" data-bs-toggle="tab" data-bs-target="#pr-pane" type="button" role="tab">
            Purchase Request <span class="badge bg-secondary ms-1">{{ $purchaseRequests->total() }}</span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="draft-tab" data-bs-toggle="tab" data-bs-target="#draft-pane" type="button" role="tab">
            Draft (Arsip) <span class="badge bg-dark ms-1">{{ $draft->total() + $draftPR->total() }}</span>
        </button>
    </li>
</ul>

<div class="tab-content" id="laporanTabContent">

    {{-- PO AKTIF --}}
    <div class="tab-pane fade show active" id="po-pane" role="tabpanel">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light">
                        <tr><th>No. PO</th><th>Asal</th><th>Vendor</th><th>Status</th><th>Tanggal</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse($poAktif as $po)
                        <tr>
                            <td>{{ $po->kode }}</td>
                            <td>
                                @if($po->purchase_request_id)
                                    {{ $po->purchaseRequest->kode }}
                                @else
                                    <span class="badge bg-secondary">Langsung (Tanpa PR)</span>
                                @endif
                            </td>
                            <td>{{ $po->vendorNames() }}</td>
                            <td><span class="badge bg-{{ $po->statusBadge() }} badge-status">{{ $po->statusLabel() }}</span></td>
                            <td>{{ $po->created_at->format('d M Y') }}</td>
                            <td><a href="{{ route('purchase-orders.show', $po) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada PO yang sedang berjalan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $poAktif->links() }}</div>
        </div>
    </div>

    {{-- PURCHASE REQUEST --}}
    <div class="tab-pane fade" id="pr-pane" role="tabpanel">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light">
                        <tr><th>Kode</th><th>Kapal</th><th>Dibuat Oleh</th><th>Status</th><th>Tanggal</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse($purchaseRequests as $pr)
                        <tr>
                            <td>{{ $pr->kode }}</td>
                            <td>{{ $pr->kapal }}</td>
                            <td>{{ $pr->user->name }}</td>
                            <td><span class="badge bg-{{ $pr->statusBadge() }} badge-status">{{ $pr->statusLabel() }}</span></td>
                            <td>{{ $pr->created_at->format('d M Y') }}</td>
                            <td><a href="{{ route('purchase-requests.show', $pr) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada Purchase Request.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $purchaseRequests->links() }}</div>
        </div>
    </div>

    {{-- DRAFT --}}
    <div class="tab-pane fade" id="draft-pane" role="tabpanel">
        <p class="text-muted small">PO tanpa PR masuk Draft setelah barang diterima gudang. PO dari PR masuk Draft setelah barang dikonfirmasi sampai di kapal.</p>
        <h6 class="mb-2">Purchase Order</h6>
        <div class="card mb-4">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light">
                        <tr><th>No. PO</th><th>Asal</th><th>Vendor</th><th>Masuk Draft</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse($draft as $po)
                        <tr>
                            <td>{{ $po->kode }}</td>
                            <td>
                                @if($po->purchase_request_id)
                                    {{ $po->purchaseRequest->kode }}
                                @else
                                    <span class="badge bg-secondary">Langsung (Tanpa PR)</span>
                                @endif
                            </td>
                            <td>{{ $po->vendorNames() }}</td>
                            <td>{{ $po->draft_at?->format('d M Y H:i') ?? '-' }}</td>
                            <td><a href="{{ route('purchase-orders.show', $po) }}" class="btn btn-sm btn-outline-secondary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada PO yang masuk Draft.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $draft->links() }}</div>
        </div>

        <h6 class="mb-2">Purchase Request</h6>
        <p class="text-muted small">PR masuk Draft otomatis setelah barangnya dikonfirmasi sampai di kapal (hilang dari daftar PR aktif).</p>
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light">
                        <tr><th>Kode</th><th>Kapal</th><th>Dibuat Oleh</th><th>Masuk Draft</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse($draftPR as $pr)
                        <tr>
                            <td>{{ $pr->kode }}</td>
                            <td>{{ $pr->kapal }}</td>
                            <td>{{ $pr->user->name }}</td>
                            <td>{{ $pr->draft_at?->format('d M Y H:i') ?? '-' }}</td>
                            <td><a href="{{ route('purchase-requests.show', $pr) }}" class="btn btn-sm btn-outline-secondary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada PR yang masuk Draft.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $draftPR->links() }}</div>
        </div>
    </div>

</div>
@endsection

@section('scripts')
<script>
    // Ingat tab yang sedang dibuka: setelah pindah halaman (paginator) atau reload, tab yang sama tetap aktif.
    (function () {
        var tombol = {};
        document.querySelectorAll('#laporanTab [data-bs-target]').forEach(function (b) {
            tombol[b.getAttribute('data-bs-target')] = b;
            b.addEventListener('shown.bs.tab', function () {
                history.replaceState(null, '', location.pathname + location.search + b.getAttribute('data-bs-target'));
            });
        });
        if (tombol[location.hash]) { tombol[location.hash].click(); }
    })();
</script>
@endsection
