<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Fitur Retur: dilaporkan akun Dek/Admin saat konfirmasi barang diterima di kapal,
    // kalau ternyata barang yang datang LEBIH banyak dari yang seharusnya (kelebihan kirim).
    public function up(): void
    {
        Schema::create('goods_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goods_delivery_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nama_barang');
            $table->string('satuan')->nullable();
            $table->integer('qty_lebih');
            $table->text('alasan')->nullable();
            $table->enum('status', ['menunggu', 'diproses', 'selesai'])->default('menunggu');
            $table->foreignId('dilaporkan_oleh')->constrained('users');
            $table->foreignId('ditindak_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan_tindak_lanjut')->nullable();
            $table->timestamp('selesai_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_returns');
    }
};
