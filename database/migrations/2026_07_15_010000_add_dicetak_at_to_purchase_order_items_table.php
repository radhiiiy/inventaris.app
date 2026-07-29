<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            // Menandai kapan item ini pertama kali ikut tercetak di dokumen PDF PO.
            // Dipakai supaya barang menyusul (baru diisi vendor) yang dicetak ulang HANYA
            // menampilkan batch baru itu saja - barang yang sudah pernah tercetak sebelumnya
            // tidak ikut tampil lagi di cetakan berikutnya.
            $table->timestamp('dicetak_at')->nullable()->after('vendor_id');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('dicetak_at');
        });
    }
};
