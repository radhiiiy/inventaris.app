@extends('layouts.app')
@section('title', 'Retur Barang')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Retur Barang (Kelebihan Kirim)</h4>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                <option value="menunggu" @selected(request('status', 'menunggu')=='menunggu')>Menunggu (Aktif)</option>
                <option value="selesai" @selected(request('status')=='selesai')>Riwayat Selesai</option>
                <option value="semua" @selected(request('status')=='semua')>Semua Status</option>
            </select>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Surat Jalan</th><th>Kapal</th><th>Nama Barang</th><th>Qty Lebih</th>
                    <th>Dilaporkan Oleh</th><th>Status</th><th></th>
                </tr>
            </thead>
            <tbody>
            @forelse($returns as $retur)
                <tr>
                    <td>{{ $retur->goodsDelivery->kode }}</td>
                    <td>{{ $retur->goodsDelivery->purchaseRequest->kapal ?? '-' }}</td>
                    <td>{{ $retur->nama_barang }}</td>
                    <td>{{ $retur->qty_lebih }} {{ $retur->satuan }}</td>
                    <td>{{ $retur->pelapor->name }}</td>
                    <td>
                        <span class="badge bg-{{ $retur->statusBadge() }}">{{ $retur->statusLabel() }}</span>
                        @if($retur->alasan)<div class="small text-muted mt-1">{{ $retur->alasan }}</div>@endif
                    </td>
                    <td class="d-flex gap-2">
                        @if(auth()->user()->canProcessReturn())
                            @if($retur->status === 'menunggu')
                            <form method="POST" action="{{ route('returns.konfirmasi', $retur) }}"
                                onsubmit="return confirm('Konfirmasi retur ini? Stok gudang akan otomatis bertambah {{ $retur->qty_lebih }} {{ $retur->satuan }}.');">
                                @csrf
                                <button class="btn btn-sm btn-success"><i class="bi bi-check-circle"></i> Konfirmasi (Tambah Stok)</button>
                            </form>
                            @else
                            <form method="POST" action="{{ route('returns.revert', $retur) }}"
                                onsubmit="return confirm('Batalkan konfirmasi retur ini? Stok gudang akan dikurangi kembali.');">
                                @csrf
                                <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Batalkan</button>
                            </form>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada retur yang dilaporkan.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-3">{{ $returns->links() }}</div>
@endsection
