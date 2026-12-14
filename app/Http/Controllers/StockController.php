<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    // admin, logistik, gudang bisa melihat stok. dek tidak.
    public function index(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $query = $this->filterStok($request);

        $ringkasan = [
            'total' => Stock::count(),
            'habis' => Stock::where('qty', 0)->count(),
            'tersedia' => Stock::where('qty', '>', 0)->count(),
        ];

        $stocks = $query->paginate(20)->withQueryString();

        return view('stocks.index', compact('stocks', 'ringkasan'));
    }

    // Filter bersama untuk daftar stok & ekspor: pencarian nama/part number + filter stok habis/tersedia.
    private function filterStok(Request $request)
    {
        $query = Stock::orderBy('nama_barang');

        if ($request->filled('q')) {
            $kata = addcslashes($request->q, '%_\\');
            $query->where(function ($sub) use ($kata) {
                $sub->where('nama_barang', 'like', "%{$kata}%")
                    ->orWhere('part_number', 'like', "%{$kata}%")
                    ->orWhere('kode_barang_dikapal', 'like', "%{$kata}%");
            });
        }

        if ($request->input('stok') === 'habis') {
            $query->where('qty', 0);
        } elseif ($request->input('stok') === 'tersedia') {
            $query->where('qty', '>', 0);
        }

        return $query;
    }

    // Kartu stok: riwayat semua pergerakan (masuk/keluar) satu barang beserta asal transaksinya.
    public function show(Stock $stock)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $movements = $stock->movements()->latest('id')->paginate(25);
        $total = [
            'masuk' => (int) $stock->movements()->where('tipe', 'masuk')->sum('qty'),
            'keluar' => (int) $stock->movements()->where('tipe', 'keluar')->sum('qty'),
        ];

        return view('stocks.show', compact('stock', 'movements', 'total'));
    }

    // Ekspor daftar stok (sesuai filter yang sedang aktif) ke CSV - bisa dibuka langsung di Excel.
    public function export(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $query = $this->filterStok($request);
        $nama = 'stok-gudang-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8 dengan benar
            fputcsv($out, ['Nama Barang', 'Part Number', 'Kode Barang di Kapal', 'Qty', 'Satuan', 'Terakhir Diubah']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [$r->nama_barang, $r->part_number, $r->kode_barang_dikapal, $r->qty, $r->satuan, $r->updated_at?->format('Y-m-d H:i')]);
                }
            });
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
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
            'qty' => ['required', 'integer', 'min:1', 'max:1000000'],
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
            'qty' => ['required', 'integer', 'min:0', 'max:100000000'],
            'part_number' => ['nullable', 'string', 'max:100'],
        ]);

        // part_number hanya diubah kalau memang dikirim oleh form. Form koreksi qty di daftar stok
        // hanya mengirim qty - dulu itu ikut menghapus part number barang (ditimpa NULL).
        $partNumber = $request->has('part_number')
            ? Stock::normalizePartNumber($data['part_number'] ?? null)
            : $stock->part_number;

        $sudahDipakai = Stock::queryUntuk($stock->nama_barang, $partNumber)
            ->where('id', '!=', $stock->id)
            ->exists();
        if ($sudahDipakai) {
            return back()->withErrors([
                'part_number' => "Kombinasi nama barang \"{$stock->nama_barang}\" dengan part number ini sudah dipakai barang lain di stok.",
            ]);
        }

        DB::transaction(function () use ($stock, $data, $partNumber) {
            $stock = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $stock->update(['part_number' => $partNumber]);
            // Selisih qty dicatat sebagai pergerakan stok (tampil di kartu stok), bukan menimpa diam-diam.
            $stock->sesuaikan((int) $data['qty']);
        });

        return back()->with('success', 'Stok berhasil diperbarui.');
    }
}
