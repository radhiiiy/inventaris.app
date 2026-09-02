<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            // Kolom keterangan bebas per baris barang, menggantikan tombol hapus baris
            // di form Buat PO (baris tidak lagi bisa dihapus, cukup diisi keterangan).
            $table->string('keterangan')->nullable()->after('harga_satuan');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('keterangan');
        });
    }
};
