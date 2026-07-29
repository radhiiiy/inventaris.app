<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tambah status baru: ditolak (PR ditolak oleh admin/logistik/gudang)
        DB::statement("ALTER TABLE purchase_requests MODIFY status ENUM(
            'menunggu_diproses',
            'diproses',
            'selesai',
            'draft',
            'ditolak'
        ) NOT NULL DEFAULT 'menunggu_diproses'");

        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->text('alasan_tolak')->nullable()->after('keterangan');
            $table->foreignId('ditolak_oleh')->nullable()->after('alasan_tolak')->constrained('users')->nullOnDelete();
            $table->timestamp('ditolak_at')->nullable()->after('ditolak_oleh');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ditolak_oleh');
            $table->dropColumn(['alasan_tolak', 'ditolak_at']);
        });

        DB::statement("ALTER TABLE purchase_requests MODIFY status ENUM(
            'menunggu_diproses',
            'diproses',
            'selesai',
            'draft'
        ) NOT NULL DEFAULT 'menunggu_diproses'");
    }
};
