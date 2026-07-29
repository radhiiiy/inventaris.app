<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_delivery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_delivery_id')->constrained()->cascadeOnDelete();
            $table->string('nama_barang');
            $table->unsignedInteger('qty');
            $table->string('satuan')->default('pcs');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_delivery_items');
    }
};
