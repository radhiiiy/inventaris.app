<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class VendorController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $query = Vendor::orderBy('nama');

        if ($request->filled('q')) {
            $kata = addcslashes($request->q, '%_\\');
            $query->where(function ($q) use ($kata) {
                $q->where('nama', 'like', "%{$kata}%")
                    ->orWhere('kontak', 'like', "%{$kata}%")
                    ->orWhere('alamat', 'like', "%{$kata}%");
            });
        }

        $vendors = $query->paginate(20)->withQueryString();

        return view('vendors.index', compact('vendors'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $data = $request->validate([
            // Nama vendor harus unik (tidak peka huruf besar/kecil) supaya tidak ada vendor kembar di daftar PO.
            'nama' => ['required', 'string', 'max:255', Rule::unique('vendors', 'nama')],
            'kontak' => ['nullable', 'string', 'max:255'],
            'alamat' => ['nullable', 'string'],
        ], [
            'nama.unique' => 'Vendor dengan nama ini sudah ada.',
        ]);

        Vendor::create($data);

        return back()->with('success', 'Vendor berhasil ditambahkan.');
    }

    // Ubah data vendor (nama, kontak, alamat). Perubahan nama otomatis berlaku di semua PO
    // karena PO merujuk ke vendor lewat ID, bukan lewat teks.
    public function update(Request $request, Vendor $vendor)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255', Rule::unique('vendors', 'nama')->ignore($vendor->id)],
            'kontak' => ['nullable', 'string', 'max:255'],
            'alamat' => ['nullable', 'string'],
        ], [
            'nama.unique' => 'Vendor dengan nama ini sudah ada.',
        ]);

        $vendor->update($data);

        return back()->with('success', "Data vendor \"{$vendor->nama}\" berhasil diperbarui.");
    }
}
