<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Setiap item PO sekarang bisa punya vendor sendiri-sendiri,
        // karena satu PO seringkali berisi barang dari beberapa vendor berbeda.
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('purchase_order_id')->constrained()->nullOnDelete();
        });

        // Isi vendor_id item dengan vendor utama PO (data lama) supaya tidak kosong.
        DB::statement('UPDATE purchase_order_items poi
            INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id
            SET poi.vendor_id = po.vendor_id
            WHERE poi.vendor_id IS NULL');

        // vendor_id di purchase_orders jadi opsional (dipakai sebagai vendor utama/ringkasan saja).
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['vendor_id']);
        });

        DB::statement('ALTER TABLE purchase_orders MODIFY vendor_id BIGINT UNSIGNED NULL');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('vendor_id')->references('id')->on('vendors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['vendor_id']);
        });

        DB::statement('ALTER TABLE purchase_orders MODIFY vendor_id BIGINT UNSIGNED NOT NULL');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('vendor_id')->references('id')->on('vendors');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['vendor_id']);
            $table->dropColumn('vendor_id');
        });
    }
};
