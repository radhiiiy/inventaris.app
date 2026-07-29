<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) purchase_request_id jadi opsional -> mendukung PO Langsung (tanpa PR)
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['purchase_request_id']);
        });

        DB::statement('ALTER TABLE purchase_orders MODIFY purchase_request_id BIGINT UNSIGNED NULL');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('purchase_request_id')->references('id')->on('purchase_requests')->nullOnDelete();
        });

        // 2) tambah status baru: dikirim_ke_kapal (menunggu konfirmasi kapal) & draft (arsip/selesai)
        DB::statement("ALTER TABLE purchase_orders MODIFY status ENUM(
            'dibuat',
            'diterima_vendor',
            'diproses_vendor',
            'dikirim_ke_gudang',
            'barang_diterima',
            'dikirim_ke_kapal',
            'draft'
        ) NOT NULL DEFAULT 'dibuat'");

        // 3) catat kapan PO masuk ke draft
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->timestamp('draft_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('draft_at');
        });

        DB::statement("ALTER TABLE purchase_orders MODIFY status ENUM(
            'dibuat',
            'diterima_vendor',
            'diproses_vendor',
            'dikirim_ke_gudang',
            'barang_diterima'
        ) NOT NULL DEFAULT 'dibuat'");

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['purchase_request_id']);
        });

        DB::statement('ALTER TABLE purchase_orders MODIFY purchase_request_id BIGINT UNSIGNED NOT NULL');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('purchase_request_id')->references('id')->on('purchase_requests')->cascadeOnDelete();
        });
    }
};
