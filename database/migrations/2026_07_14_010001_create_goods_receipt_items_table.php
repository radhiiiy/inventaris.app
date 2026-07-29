<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nama_barang');
            $table->unsignedInteger('qty');
            $table->string('satuan');
            $table->timestamps();
        });

        // Data lama: catat rincian item untuk Berita Acara Penerimaan yang sudah ada sebelumnya.
        \Illuminate\Support\Facades\DB::statement("INSERT INTO goods_receipt_items
                (goods_receipt_id, purchase_order_item_id, nama_barang, qty, satuan, created_at, updated_at)
            SELECT gr.id, poi.id, poi.nama_barang, poi.qty, poi.satuan, NOW(), NOW()
            FROM goods_receipts gr
            INNER JOIN purchase_order_items poi ON poi.purchase_order_id = gr.purchase_order_id");
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
    }
};
