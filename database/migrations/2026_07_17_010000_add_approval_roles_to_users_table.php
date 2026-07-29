<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Tambah 3 role approval baru: dpa, kapten, kepala_cabang
        DB::statement("ALTER TABLE users MODIFY role ENUM(
            'admin','dek','logistik','gudang','dpa','kapten','kepala_cabang'
        ) NOT NULL DEFAULT 'dek'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY role ENUM(
            'admin','dek','logistik','gudang'
        ) NOT NULL DEFAULT 'dek'");
    }
};
