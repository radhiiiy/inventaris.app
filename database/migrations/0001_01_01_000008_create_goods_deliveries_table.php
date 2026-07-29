<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goods_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique();
            $table->foreignId('purchase_request_id')->constrained();
            $table->foreignId('dikirim_oleh')->constrained('users');
            $table->date('tanggal_kirim');
            $table->string('surat_jalan_path')->nullable();
            $table->enum('status', ['dikirim_ke_kapal', 'selesai'])->default('dikirim_ke_kapal');
            $table->timestamp('diterima_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_deliveries');
    }
};
