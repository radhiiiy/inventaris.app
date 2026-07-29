@extends('layouts.app')
@section('title', 'Stok Gudang')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">Stok Gudang</h4>
        <a href="{{ route('stocks.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Tambah Barang
            Manual</a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-2">
            <form class="row g-2" method="GET">
                <div class="col-auto">
                    <input type="text" name="q" class="form-control form-control-sm"
                        placeholder="Cari nama barang / part number..." value="{{ request('q') }}">
                </div>
                <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Cari</button></div>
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
                        @if (auth()->user()->isAdmin())
                            <th style="width:320px">Aksi</th>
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
                            <td colspan="6" class="text-center text-muted py-4">Belum ada data stok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">{{ $stocks->links() }}</div>
    </div>
@endsection
