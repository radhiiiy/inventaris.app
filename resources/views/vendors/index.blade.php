@extends('layouts.app')
@section('title', 'Vendor')

@section('content')
<h4 class="mb-4">Data Vendor</h4>

<div class="row g-3">
    <div class="col-md-8">
        <div class="card">
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead class="table-light"><tr><th>Nama</th><th>Kontak</th><th>Alamat</th></tr></thead>
                    <tbody>
                    @forelse($vendors as $vendor)
                        <tr><td>{{ $vendor->nama }}</td><td>{{ $vendor->kontak ?: '-' }}</td><td>{{ $vendor->alamat ?: '-' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted py-4">Belum ada vendor.</td></tr>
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
                        <input type="text" name="nama" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Kontak</label>
                        <input type="text" name="kontak" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Alamat</label>
                        <textarea name="alamat" class="form-control" rows="2"></textarea>
                    </div>
                    <button class="btn btn-primary btn-sm">Simpan</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
