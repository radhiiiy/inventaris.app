<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tambah status baru: draft (arsip, PR hilang dari daftar aktif
        // setelah barang dikonfirmasi sampai di kapal)
        DB::statement("ALTER TABLE purchase_requests MODIFY status ENUM(
            'menunggu_diproses',
            'diproses',
            'selesai',
            'draft'
        ) NOT NULL DEFAULT 'menunggu_diproses'");

        // Catat kapan PR masuk ke draft
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->timestamp('draft_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('draft_at');
        });

        DB::statement("ALTER TABLE purchase_requests MODIFY status ENUM(
            'menunggu_diproses',
            'diproses',
            'selesai'
        ) NOT NULL DEFAULT 'menunggu_diproses'");
    }
};
