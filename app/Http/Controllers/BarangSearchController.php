<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequestItem;
use App\Models\Stock;
use Illuminate\Http\Request;

class BarangSearchController extends Controller
{
    // Endpoint AJAX untuk dropdown "Nama Barang" yang bisa dicari (search-as-you-type).
    // Sengaja query ke database per-request (bukan load semua data ke halaman) supaya
    // tetap cepat walau data barang sudah ribuan baris.
    //
    // Sumber data digabung dari:
    // - stocks: master data barang yang sudah pernah masuk gudang (nama_barang unik)
    // - purchase_request_items: nama barang yang pernah diminta tapi belum tentu ada di stok
    public function search(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        $limit = 20;

        $stockQuery = Stock::query()->select(['nama_barang', 'part_number', 'kode_barang_dikapal', 'satuan']);
        if ($q !== '') {
            $stockQuery->where(function ($sub) use ($q) {
                $sub->where('nama_barang', 'like', '%' . $q . '%')
                    ->orWhere('part_number', 'like', '%' . $q . '%')
                    ->orWhere('kode_barang_dikapal', 'like', '%' . $q . '%');
            });
        }
        $dariStok = $stockQuery->orderBy('nama_barang')->limit($limit)->get();

        // Kunci gabungan nama_barang + part_number - supaya barang dengan nama sama
        // tapi part number berbeda (part number boleh kosong) tetap muncul sebagai
        // baris terpisah di dropdown, bukan saling menimpa satu sama lain.
        $buatKey = fn ($nama, $partNumber) => strtolower(trim($nama)) . '|' . strtolower(trim((string) $partNumber));

        $hasil = collect();
        foreach ($dariStok as $item) {
            $key = $buatKey($item->nama_barang, $item->part_number);
            if (trim($item->nama_barang) === '') {
                continue;
            }
            $hasil->put($key, [
                'nama_barang' => $item->nama_barang,
                'part_number' => $item->part_number,
                'kode_barang_dikapal' => $item->kode_barang_dikapal,
                'satuan' => $item->satuan,
            ]);
        }

        // Lengkapi dari riwayat Purchase Request kalau hasil dari stok belum cukup
        // (mis. barang baru yang pernah diminta tapi belum pernah diterima gudang).
        if ($hasil->count() < $limit) {
            $prQuery = PurchaseRequestItem::query()
                ->select(['nama_barang', 'part_number', 'kode_barang_dikapal', 'satuan'])
                ->whereNotNull('nama_barang')
                ->where('nama_barang', '!=', '')
                ->distinct();

            if ($q !== '') {
                $prQuery->where(function ($sub) use ($q) {
                    $sub->where('nama_barang', 'like', '%' . $q . '%')
                        ->orWhere('part_number', 'like', '%' . $q . '%')
                        ->orWhere('kode_barang_dikapal', 'like', '%' . $q . '%');
                });
            }

            $dariPr = $prQuery->orderBy('nama_barang')->limit($limit)->get();

            foreach ($dariPr as $item) {
                if ($hasil->count() >= $limit) {
                    break;
                }

                $key = $buatKey($item->nama_barang, $item->part_number);
                if (trim($item->nama_barang) === '' || $hasil->has($key)) {
                    continue;
                }

                $hasil->put($key, [
                    'nama_barang' => $item->nama_barang,
                    'part_number' => $item->part_number,
                    'kode_barang_dikapal' => $item->kode_barang_dikapal,
                    'satuan' => $item->satuan ?: 'pcs',
                ]);
            }
        }

        return response()->json(
            $hasil->values()->sortBy('nama_barang')->values()->take($limit)
        );
    }
}
