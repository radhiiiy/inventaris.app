@extends('layouts.app')
@section('title', 'Vendor')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <h4 class="mb-0">Data Vendor</h4>
    <form method="GET" class="d-flex gap-2">
        <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Cari nama / kontak / alamat...">
        <button class="btn btn-sm btn-outline-primary">Cari</button>
        @if(request('q'))<a href="{{ route('vendors.index') }}" class="btn btn-sm btn-link">Reset</a>@endif
    </form>
</div>

<div class="row g-3">
    <div class="col-md-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light"><tr><th>Nama</th><th>Kontak</th><th>Alamat</th><th style="width:80px"></th></tr></thead>
                    <tbody>
                    @forelse($vendors as $vendor)
                        <tr>
                            <td>{{ $vendor->nama }}</td>
                            <td>{{ $vendor->kontak ?: '-' }}</td>
                            <td>{{ $vendor->alamat ?: '-' }}</td>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                                    data-bs-target="#editVendorModal-{{ $vendor->id }}"><i class="bi bi-pencil"></i> Edit</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">{{ request('q') ? 'Tidak ada vendor yang cocok.' : 'Belum ada vendor.' }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">{{ $vendors->links() }}</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header bg-white fw-semibold">Tambah Vendor</div>
            <div class="card-body">
                <form method="POST" action="{{ route('vendors.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label">Nama Vendor</label>
                        <input type="text" name="nama" value="{{ old('nama') }}" class="form-control @error('nama') is-invalid @enderror" required>
                        @error('nama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Kontak</label>
                        <input type="text" name="kontak" value="{{ old('kontak') }}" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Alamat</label>
                        <textarea name="alamat" class="form-control" rows="2">{{ old('alamat') }}</textarea>
                    </div>
                    <button class="btn btn-primary btn-sm">Simpan</button>
                </form>
            </div>
        </div>
    </div>
</div>

@foreach($vendors as $vendor)
<div class="modal fade" id="editVendorModal-{{ $vendor->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('vendors.update', $vendor) }}" class="modal-content">
            @csrf @method('PATCH')
            <div class="modal-header">
                <h5 class="modal-title">Edit Vendor</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label">Nama Vendor</label>
                    <input type="text" name="nama" value="{{ $vendor->nama }}" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label">Kontak</label>
                    <input type="text" name="kontak" value="{{ $vendor->kontak }}" class="form-control">
                </div>
                <div class="mb-2">
                    <label class="form-label">Alamat</label>
                    <textarea name="alamat" class="form-control" rows="2">{{ $vendor->alamat }}</textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button class="btn btn-primary">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endforeach
@endsection
