<?php

namespace Database\Seeders;

use App\Models\Stock;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 4 akun default sesuai role
        User::create([
            'name' => 'Administrator',
            'email' => 'admin@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Mualim Dek KM Nusantara',
            'email' => 'dek@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'dek',
            'kapal' => 'KM Nusantara Jaya',
        ]);

        User::create([
            'name' => 'Staff Logistik',
            'email' => 'logistik@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'logistik',
        ]);

        User::create([
            'name' => 'Staff Gudang',
            'email' => 'gudang@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'gudang',
        ]);

        // 3 akun approval PR - PO baru bisa dibuat setelah ketiganya menyetujui
        User::create([
            'name' => 'DPA',
            'email' => 'dpa@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'dpa',
        ]);

        User::create([
            'name' => 'Kapten',
            'email' => 'kapten@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'kapten',
        ]);

        User::create([
            'name' => 'Kepala Cabang',
            'email' => 'kepala_cabang@kapal.test',
            'password' => Hash::make('password'),
            'role' => 'kepala_cabang',
        ]);
 
        // Data contoh vendor
        Vendor::create(['nama' => 'PT Sumber Marine Supply', 'kontak' => '0812-3456-7890', 'alamat' => 'Jakarta Utara']);
        Vendor::create(['nama' => 'CV Bahari Sejahtera', 'kontak' => '0813-2233-4455', 'alamat' => 'Surabaya']);

        // Data contoh stok gudang
        Stock::create(['nama_barang' => 'Oli Mesin 20L', 'satuan' => 'drum', 'qty' => 10]);
        Stock::create(['nama_barang' => 'Tali Tambang 10mm', 'satuan' => 'roll', 'qty' => 5]);
        Stock::create(['nama_barang' => 'Sarung Tangan Safety', 'satuan' => 'pasang', 'qty' => 50]);
    }
}
