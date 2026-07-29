<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // PERBAIKAN: surat jalan (goods_delivery_items) sebelumnya hanya menyimpan
    // nama_barang, sehingga saat ada 2 barang dengan nama sama tapi part number
    // berbeda, sistem tidak bisa membedakan mana yang mana ketika mengurangi/
    // mengembalikan stok gudang. Sekarang part_number ikut disalin dari item PO.
    public function up(): void
    {
        Schema::table('goods_delivery_items', function (Blueprint $table) {
            $table->string('part_number')->nullable()->after('nama_barang');
        });

        // Isi data lama dari purchase_order_items yang terhubung, kalau ada.
        DB::statement(<<<'SQL'
            UPDATE goods_delivery_items gdi
            INNER JOIN purchase_order_items poi ON poi.id = gdi.purchase_order_item_id
            SET gdi.part_number = poi.part_number
            WHERE poi.part_number IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        Schema::table('goods_delivery_items', function (Blueprint $table) {
            $table->dropColumn('part_number');
        });
    }
};
