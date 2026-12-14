@extends('layouts.app')
@section('title', 'Stok Gudang')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">Stok Gudang</h4>
        <div class="d-flex gap-2">
            <a href="{{ route('stocks.export', request()->only(['q', 'stok'])) }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-spreadsheet"></i> Ekspor CSV</a>
            <a href="{{ route('stocks.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Barang Manual</a>
        </div>
    </div>

    <div class="d-flex gap-2 flex-wrap mb-3">
        <a href="{{ route('stocks.index', request()->only('q')) }}" class="badge text-decoration-none bg-{{ !request('stok') ? 'primary' : 'secondary' }} fs-6 fw-normal">Semua ({{ $ringkasan['total'] }})</a>
        <a href="{{ route('stocks.index', array_merge(request()->only('q'), ['stok' => 'tersedia'])) }}" class="badge text-decoration-none bg-{{ request('stok') === 'tersedia' ? 'success' : 'secondary' }} fs-6 fw-normal">Tersedia ({{ $ringkasan['tersedia'] }})</a>
        <a href="{{ route('stocks.index', array_merge(request()->only('q'), ['stok' => 'habis'])) }}" class="badge text-decoration-none bg-{{ request('stok') === 'habis' ? 'danger' : 'secondary' }} fs-6 fw-normal">Habis ({{ $ringkasan['habis'] }})</a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-2">
            <form class="row g-2" method="GET">
                <div class="col-auto">
                    <input type="text" name="q" class="form-control form-control-sm"
                        placeholder="Cari nama barang / part number..." value="{{ request('q') }}">
                </div>
                @if(request('stok'))<input type="hidden" name="stok" value="{{ request('stok') }}">@endif
                <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Cari</button></div>
                @if(request('q'))<div class="col-auto"><a href="{{ route('stocks.index', request()->only('stok')) }}" class="btn btn-sm btn-link">Reset</a></div>@endif
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Nama Barang</th>
                        <th>Part Number</th>
                        <th>Kode Barang (Dikapal)</th>
                        <th>Satuan</th>
                        <th>Qty</th>
                        <th style="width:90px">Riwayat</th>
                        @if (auth()->user()->isAdmin())
                            <th style="width:220px">Koreksi Qty</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($stocks as $stock)
                        <tr>
                            <td>{{ $stock->nama_barang }}</td>
                            <td>{{ $stock->part_number ?: '-' }}</td>
                            <td>{{ $stock->kode_barang_dikapal ?: '-' }}</td>
                            <td>{{ $stock->satuan }}</td>
                            <td><span
                                    class="badge bg-{{ $stock->qty > 0 ? 'success' : 'danger' }}">{{ $stock->qty }}</span>
                            </td>
                            <td><a href="{{ route('stocks.show', $stock) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-clock-history"></i> Kartu</a></td>
                            @if (auth()->user()->isAdmin())
                                <td>
                                    <form method="POST" action="{{ route('stocks.update', $stock) }}" class="d-flex gap-1">
                                        @csrf @method('PATCH')
                                        <input type="number" name="qty" value="{{ $stock->qty }}"
                                            class="form-control form-control-sm" min="0" style="width:90px">
                                        <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">{{ request('q') || request('stok') ? 'Tidak ada barang yang cocok dengan filter.' : 'Belum ada data stok.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $stocks->links() }}</div>
    </div>
@endsection
