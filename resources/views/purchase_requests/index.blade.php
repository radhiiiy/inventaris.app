@extends('layouts.app')
@section('title', 'Purchase Request')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Purchase Request</h4>
    @if(auth()->user()->canCreatePR())
        <a href="{{ route('purchase-requests.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Buat Permintaan Barang</a>
    @endif
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        <form class="row gy-2 gx-2 align-items-center" method="GET">
            <div class="col-auto">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Status (Aktif)</option>
                    <option value="menunggu_diproses" @selected(request('status')=='menunggu_diproses')>Menunggu Diproses</option>
                    <option value="diproses" @selected(request('status')=='diproses')>Diproses</option>
                    <option value="ditolak" @selected(request('status')=='ditolak')>Ditolak</option>
                    <option value="draft" @selected(request('status')=='draft')>Selesai (Draft/Arsip)</option>
                </select>
            </div>
            <div class="col-auto">
                <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Cari nama kapal atau no. PR...">
            </div>
            <div class="col-auto">
                <button class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i> Cari</button>
                @if(request('q'))
                    <a href="{{ route('purchase-requests.index', ['status' => request('status')]) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Kode</th>
                    <th>Kapal</th>
                    @unless(auth()->user()->isDek())<th>Dibuat Oleh</th>@endunless
                    <th>Status</th>
                    <th>Tanggal</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($purchaseRequests as $pr)
                <tr>
                    <td>{{ $pr->kode }}</td>
                    <td>{{ $pr->kapal }}</td>
                    @unless(auth()->user()->isDek())<td>{{ $pr->user->name }}</td>@endunless
                    <td>
                        <span class="badge bg-{{ $pr->statusBadge() }} badge-status">{{ $pr->statusLabel() }}</span>
                        @if($pr->isBelumDiupload())
                            <span class="badge bg-secondary" title="Draft - belum diupload, belum terlihat bagi yang mengeksekusi"><i class="bi bi-pencil-square"></i> Draft (Belum Diupload)</span>
                        @endif
                        @if($pr->butuhReminder())
                            <span class="badge bg-danger" title="Masih ada barang yang belum lengkap sampai di kapal"><i class="bi bi-bell"></i> Belum Lengkap</span>
                        @endif
                    </td>
                    <td>{{ $pr->created_at->format('d M Y H:i') }}</td>
                    <td>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown">Aksi</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="{{ route('purchase-requests.show', $pr) }}"><i class="bi bi-eye me-2"></i>Detail</a></li>
                                @if($pr->bisaDiedit() && (auth()->user()->isAdmin() || $pr->user_id === auth()->id()))
                                    <li><a class="dropdown-item" href="{{ route('purchase-requests.edit', $pr) }}"><i class="bi bi-pencil me-2"></i>Edit Draft</a></li>
                                    <li>
                                        <form method="POST" action="{{ route('purchase-requests.upload', $pr) }}" onsubmit="return confirm('Upload PR {{ $pr->kode }} sekarang? Setelah diupload, PR akan terlihat oleh approval/eksekutor dan tidak bisa diedit lagi.');">
                                            @csrf
                                            <button type="submit" class="dropdown-item text-primary"><i class="bi bi-cloud-upload me-2"></i>Upload PR</button>
                                        </form>
                                    </li>
                                @endif
                                @if(auth()->user()->canExecuteWarehouseFlow() && $pr->bisaDihapus())
                                    <li>
                                        <form method="POST" action="{{ route('purchase-requests.destroy', $pr) }}" onsubmit="return confirm('Yakin hapus Purchase Request {{ $pr->kode }}? Tindakan ini tidak bisa dibatalkan.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Hapus PR</button>
                                        </form>
                                    </li>
                                @elseif($pr->isBelumDiupload() && (auth()->user()->isAdmin() || $pr->user_id === auth()->id()))
                                    <li>
                                        <form method="POST" action="{{ route('purchase-requests.destroy', $pr) }}" onsubmit="return confirm('Yakin hapus draft Purchase Request {{ $pr->kode }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Hapus Draft</button>
                                        </form>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada Purchase Request.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">{{ $purchaseRequests->links() }}</div>
</div>
@endsection
