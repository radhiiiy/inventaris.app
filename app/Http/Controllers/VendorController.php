<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VendorController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);
        $vendors = Vendor::orderBy('nama')->paginate(20);
        return view('vendors.index', compact('vendors'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->canExecuteWarehouseFlow(), 403);

        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'kontak' => ['nullable', 'string', 'max:255'],
            'alamat' => ['nullable', 'string'],
        ]);

        Vendor::create($data);

        return back()->with('success', 'Vendor berhasil ditambahkan.');
    }
}
