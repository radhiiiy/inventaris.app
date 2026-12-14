<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Akun default per role. Aman dijalankan berulang: akun yang emailnya sudah ada
     * dibiarkan apa adanya (password yang sudah diganti TIDAK ditimpa).
     * PENTING: ganti semua password default ini setelah login pertama di server produksi.
     */
    public function run(): void
    {
        $akun = [
            ['name' => 'Administrator', 'email' => 'superadmin@Trimas.com', 'password' => 'Trimas-admin2026', 'role' => 'admin'],
            ['name' => 'Mualim I', 'email' => 'dek@Trimas.com', 'password' => 'Trimas-dek2026', 'role' => 'dek', 'kapal' => 'Trimas Laila'],
            ['name' => 'Staff Logistik', 'email' => 'logistik@Trimas.com', 'password' => 'Trimas-logistik2026', 'role' => 'logistik'],
            ['name' => 'Staff Gudang', 'email' => 'gudang@Trimas.com', 'password' => 'Trimas-gudang2026', 'role' => 'gudang'],
            ['name' => 'DPA', 'email' => 'dpa@Trimas.com', 'password' => 'Trimas-dpa2026', 'role' => 'dpa'],
            ['name' => 'Kapten', 'email' => 'kapten@Trimas.com', 'password' => 'Trimas-kapten2026', 'role' => 'kapten'],
            ['name' => 'Kepala Cabang', 'email' => 'kepala_cabang@Trimas.com', 'password' => 'Trimas-kacab2026', 'role' => 'kepala_cabang'],
        ];

        foreach ($akun as $a) {
            User::firstOrCreate(
                ['email' => $a['email']],
                [
                    'name' => $a['name'],
                    'password' => Hash::make($a['password']),
                    'role' => $a['role'],
                    'kapal' => $a['kapal'] ?? null,
                ]
            );
        }
    }
}
