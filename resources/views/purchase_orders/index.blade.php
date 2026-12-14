@extends('layouts.app')
@section('title', 'Purchase Order')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Purchase Order</h4>
    <div class="d-flex gap-2">
        <a href="{{ route('laporan.index') }}" class="btn btn-outline-secondary"><i class="bi bi-archive"></i> Lihat Draft / Laporan</a>
        <a href="{{ route('purchase-orders.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Buat Purchase Order</a>
    </div>
</div>
<p class="text-muted small">Daftar ini hanya menampilkan PO yang masih berjalan. PO yang sudah selesai otomatis dipindah ke <a href="{{ route('laporan.index') }}">Draft (Laporan)</a>.</p>

<div class="card mb-3">
    <div class="card-body py-2">
        <form class="row gy-2 gx-2 align-items-center" method="GET">
            <div class="col-auto">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Status (Aktif)</option>
                    @foreach(['dibuat' => 'PO Dibuat', 'diterima_vendor' => 'Diterima Vendor', 'diproses_vendor' => 'Diproses Vendor', 'dikirim_ke_gudang' => 'Dikirim ke Gudang', 'barang_diterima' => 'Barang Diterima', 'dikirim_ke_kapal' => 'Dikirim ke Kapal'] as $kode => $label)
                        <option value="{{ $kode }}" @selected(request('status') == $kode)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Cari nama vendor atau no. PO...">
            </div>
            <div class="col-auto">
                <button class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i> Cari</button>
                @if(request('q'))
                    <a href="{{ route('purchase-orders.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead class="table-light">
                <tr><th>No. PO</th><th>No. Request</th><th>Vendor</th><th>Total</th><th>Status</th><th>Tanggal</th><th>Aksi</th></tr>
            </thead>
            <tbody>
                @forelse($purchaseOrders as $po)
                <tr>
                    <td>{{ $po->kode }}</td>
                    <td>
                        @if($po->purchase_request_id)
                            {{ $po->purchaseRequest->kode }}
                        @else
                            <span class="badge bg-secondary">Langsung (Tanpa PR)</span>
                        @endif
                    </td>
                    <td>{{ $po->vendorNames() }} @if($po->isMultiVendor())<span class="badge bg-info">Multi-Vendor</span>@endif</td>
                    <td>Rp {{ number_format($po->items->sum(fn($i) => $i->qty * $i->harga_satuan), 0, ',', '.') }}</td>
                    <td>
                        <span class="badge bg-{{ $po->statusBadge() }} badge-status">{{ $po->statusLabel() }}</span>
                        @if($po->butuhReminder())
                            <span class="badge bg-danger" title="Barang belum lengkap terkirim ke kapal"><i class="bi bi-bell"></i> Belum Lengkap</span>
                        @endif
                    </td>
                    <td>{{ $po->created_at->format('d M Y') }}</td>
                    <td>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown">Aksi</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="{{ route('purchase-orders.show', $po) }}"><i class="bi bi-eye me-2"></i>Detail</a></li>
                            </ul>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada Purchase Order.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">{{ $purchaseOrders->links() }}</div>
</div>
@endsection
