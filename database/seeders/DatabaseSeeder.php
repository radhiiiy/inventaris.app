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
            'email' => 'superadmin@Trimas.com',
            'password' => Hash::make('Trimas-admin2026'),
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Mualim I',
            'email' => 'dek@Trimas.com',
            'password' => Hash::make('Trimas-dek2026'),
            'role' => 'dek',
            'kapal' => 'Trimas Laila',
        ]);

        User::create([
            'name' => 'Staff Logistik',
            'email' => 'logistik@Trimas.com',
            'password' => Hash::make('Trimas-logistik2026'),
            'role' => 'logistik',
        ]);

        User::create([
            'name' => 'Staff Gudang',
            'email' => 'gudang@Trimas.com',
            'password' => Hash::make('Trimas-gudang2026'),
            'role' => 'gudang',
        ]);

        // 3 akun approval PR - PO baru bisa dibuat setelah ketiganya menyetujui
        User::create([
            'name' => 'DPA',
            'email' => 'dpa@Trimas.com',
            'password' => Hash::make('Trimas-dpa2026'),
            'role' => 'dpa',
        ]);

        User::create([
            'name' => 'Kapten',
            'email' => 'kapten@Trimas.com',
            'password' => Hash::make('Trimas-kapten2026'),
            'role' => 'kapten',
        ]);

        User::create([
            'name' => 'Kepala Cabang',
            'email' => 'kepala_cabang@Trimas.com',
            'password' => Hash::make('Trimas-kacab2026'),
            'role' => 'kepala_cabang',
        ]);
    }
}
