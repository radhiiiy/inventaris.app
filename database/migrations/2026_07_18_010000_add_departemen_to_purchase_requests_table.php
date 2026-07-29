<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            // Departemen yang mengajukan PR: Dek atau Mesin. Dipakai untuk mengisi
            // baris "Departemen" di cetak PDF (sebelumnya hardcode "DEK/MESIN").
            $table->enum('departemen', ['dek', 'mesin'])->nullable()->after('kapal');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('departemen');
        });
    }
};
