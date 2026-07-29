<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // qty_diterima = akumulasi qty barang item ini yang sudah masuk gudang dari vendor.
        // Terpisah dari qty_terkirim (kirim ke kapal), supaya barang yang sudah ada vendor & sudah
        // sampai gudang bisa langsung dikirim ke kapal duluan, tanpa menunggu item lain yang masih
        // menunggu vendor (pending).
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->unsignedInteger('qty_diterima')->default(0)->after('qty_terkirim');
        });

        // Data lama: PO yang sudah pernah ada Berita Acara Penerimaan (goods_receipts) dulunya
        // menerima SELURUH qty item sekaligus, jadi qty_diterima = qty untuk item-item tersebut.
        \Illuminate\Support\Facades\DB::statement('UPDATE purchase_order_items poi
            INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id
            SET poi.qty_diterima = poi.qty
            WHERE EXISTS (SELECT 1 FROM goods_receipts gr WHERE gr.purchase_order_id = po.id)');
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('qty_diterima');
        });
    }
};
