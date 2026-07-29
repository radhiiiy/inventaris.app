<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StockController extends Controller
{
    // admin, logistik, gudang bisa melihat stok. dek tidak.
    public function index(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $query = Stock::orderBy('nama_barang');

        if ($request->filled('q')) {
            $query->where(function ($sub) use ($request) {
                $sub->where('nama_barang', 'like', '%' . $request->q . '%')
                    ->orWhere('part_number', 'like', '%' . $request->q . '%');
            });
        }

        $stocks = $query->paginate(20)->withQueryString();

        return view('stocks.index', compact('stocks'));
    }

    // Form input manual: menambah stok barang yang sudah ada di gudang (atau barang baru)
    // tanpa melalui alur PO/PR, misal hasil stock opname atau barang titipan.
    public function create()
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        // Nama Barang sekarang pakai dropdown search AJAX (lihat BarangSearchController),
        // jadi di sini tidak perlu lagi load semua data stok ke halaman.
        return view('stocks.create');
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $data = $request->validate([
            'nama_barang' => ['required', 'string', 'max:255'],
            'part_number' => ['nullable', 'string', 'max:100'],
            'kode_barang_dikapal' => ['nullable', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:50'],
            'qty' => ['required', 'integer', 'min:1'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        // Nama barang boleh sama dengan barang lain, tapi kombinasi nama_barang + part_number
        // harus unik (part_number boleh kosong) - supaya barang dengan nama sama namun
        // part number berbeda tersimpan sebagai baris stok yang terpisah.
        $partNumber = Stock::normalizePartNumber($data['part_number'] ?? null);

        $stock = Stock::firstOrCreate(
            ['nama_barang' => $data['nama_barang'], 'part_number' => $partNumber],
            ['kode_barang_dikapal' => $data['kode_barang_dikapal'] ?? null, 'satuan' => $data['satuan'], 'qty' => 0]
        );

        // jika barang sudah ada, satuan & kode barang dikapal mengikuti input terbaru
        if ($stock->satuan !== $data['satuan'] || $stock->kode_barang_dikapal !== ($data['kode_barang_dikapal'] ?? null)) {
            $stock->update([
                'satuan' => $data['satuan'],
                'kode_barang_dikapal' => $data['kode_barang_dikapal'] ?? $stock->kode_barang_dikapal,
            ]);
        }

        $stock->tambah(
            $data['qty'],
            'manual',
            null,
            $data['keterangan'] ?: 'Input manual oleh ' . Auth::user()->name
        );

        return redirect()->route('stocks.index')
            ->with('success', "Barang \"{$stock->nama_barang}\" berhasil ditambahkan ke stok gudang secara manual (+{$data['qty']} {$data['satuan']}).");
    }

    // hanya admin yang boleh menyesuaikan stok manual
    public function update(Request $request, Stock $stock)
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $data = $request->validate([
            'qty' => ['required', 'integer', 'min:0'],
            'part_number' => ['nullable', 'string', 'max:100'],
        ]);

        $partNumber = Stock::normalizePartNumber($data['part_number'] ?? null);

        $sudahDipakai = Stock::queryUntuk($stock->nama_barang, $partNumber)
            ->where('id', '!=', $stock->id)
            ->exists();
        if ($sudahDipakai) {
            return back()->withErrors([
                'part_number' => "Kombinasi nama barang \"{$stock->nama_barang}\" dengan part number ini sudah dipakai barang lain di stok.",
            ]);
        }

        $stock->update([
            'qty' => $data['qty'],
            'part_number' => $partNumber,
        ]);

        return back()->with('success', 'Stok berhasil diperbarui.');
    }
}
