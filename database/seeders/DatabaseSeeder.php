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
            'password' => Hash::make('TrimasAdmin2026'),
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Mualim Dek KM Nusantara',
            'email' => 'dek@kapal.test',
            'password' => Hash::make('TrimasDek2026'),
            'role' => 'dek',
            'kapal' => 'KM Nusantara Jaya',
        ]);

        User::create([
            'name' => 'Staff Logistik',
            'email' => 'logistik@kapal.test',
            'password' => Hash::make('TrimasLogistik2026'),
            'role' => 'logistik',
        ]);

        User::create([
            'name' => 'Staff Gudang',
            'email' => 'gudang@kapal.test',
            'password' => Hash::make('TrimasGudang2026'),
            'role' => 'gudang',
        ]);

        // 3 akun approval PR - PO baru bisa dibuat setelah ketiganya menyetujui
        User::create([
            'name' => 'DPA',
            'email' => 'dpa@kapal.test',
            'password' => Hash::make('TrimasDPA2026'),
            'role' => 'dpa',
        ]);

        User::create([
            'name' => 'Kapten',
            'email' => 'kapten@kapal.test',
            'password' => Hash::make('Trimaskapten2026'),
            'role' => 'kapten',
        ]);

        User::create([
            'name' => 'Kepala Cabang',
            'email' => 'kepala_cabang@kapal.test',
            'password' => Hash::make('Trimaskacab2026'),
            'role' => 'kepala_cabang',
        ]);

    }
}
