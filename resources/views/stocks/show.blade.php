@extends('layouts.app')
@section('title', 'Kartu Stok - ' . $stock->nama_barang)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0">Kartu Stok: {{ $stock->nama_barang }}</h4>
            <small class="text-muted">
                Part Number: {{ $stock->part_number ?: '-' }} &middot; Kode di Kapal: {{ $stock->kode_barang_dikapal ?: '-' }}
            </small>
        </div>
        <a href="{{ route('stocks.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke Stok</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card text-center"><div class="card-body py-3">
                <div class="text-muted small">Stok Saat Ini</div>
                <div class="fs-3 fw-bold text-{{ $stock->qty > 0 ? 'success' : 'danger' }}">{{ $stock->qty }} <small class="fs-6">{{ $stock->satuan }}</small></div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card text-center"><div class="card-body py-3">
                <div class="text-muted small">Total Masuk</div>
                <div class="fs-3 fw-bold text-primary">{{ $total['masuk'] }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card text-center"><div class="card-body py-3">
                <div class="text-muted small">Total Keluar</div>
                <div class="fs-3 fw-bold text-warning">{{ $total['keluar'] }}</div>
            </div></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-white fw-semibold">Riwayat Pergerakan Stok</div>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light">
                    <tr><th>Waktu</th><th>Jenis</th><th>Qty</th><th>Asal Transaksi</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                    @php
                        $asal = [
                            'goods_receipt' => 'Barang Masuk (PO)',
                            'goods_delivery' => 'Kirim ke Kapal',
                            'goods_delivery_revert' => 'Batal Kirim (undo)',
                            'goods_return' => 'Retur Barang Lebih',
                            'goods_return_revert' => 'Batal Retur (undo)',
                            'penyesuaian' => 'Penyesuaian Stok',
                            'manual' => 'Input Manual',
                        ];
                    @endphp
                    @forelse($movements as $m)
                        <tr>
                            <td class="text-nowrap">{{ $m->created_at?->format('d M Y H:i') }}</td>
                            <td>
                                @if($m->tipe === 'masuk')
                                    <span class="badge bg-success"><i class="bi bi-arrow-down-circle"></i> Masuk</span>
                                @else
                                    <span class="badge bg-warning text-dark"><i class="bi bi-arrow-up-circle"></i> Keluar</span>
                                @endif
                            </td>
                            <td class="fw-semibold">{{ $m->tipe === 'masuk' ? '+' : '-' }}{{ $m->qty }}</td>
                            <td>{{ $asal[$m->referensi_type] ?? ($m->referensi_type ?: '-') }}</td>
                            <td>{{ $m->keterangan ?: '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada pergerakan stok untuk barang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $movements->links() }}</div>
    </div>
@endsection
