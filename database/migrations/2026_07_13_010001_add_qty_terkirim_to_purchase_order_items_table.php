<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Barang boleh dikirim ke kapal bertahap (parsial). qty_terkirim = akumulasi
        // qty yang sudah dikirim dari total qty pesanan pada item ini.
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedInteger('qty_terkirim')->default(0)->after('qty');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('qty_terkirim');
        });
    }
};
