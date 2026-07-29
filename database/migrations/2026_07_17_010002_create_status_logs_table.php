<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Log riwayat perubahan status (maju maupun revert/undo) untuk PR, PO, dan Goods Delivery.
    // Dipakai untuk fitur "kembalikan status jika salah pencet aksi".
    public function up(): void
    {
        Schema::create('status_logs', function (Blueprint $table) {
            $table->id();
            $table->string('loggable_type'); // App\Models\PurchaseRequest / PurchaseOrder / GoodsDelivery
            $table->unsignedBigInteger('loggable_id');
            $table->string('status_dari')->nullable();
            $table->string('status_ke');
            $table->enum('aksi', ['maju', 'revert'])->default('maju');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index(['loggable_type', 'loggable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_logs');
    }
};
