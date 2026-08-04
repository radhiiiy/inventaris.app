<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Fitur baru: konfirmasi "Barang Sampai di Kapal" tidak lagi cukup satu klik.
    // Alurnya sekarang: pembuat PR (dek/admin) upload foto/scan Surat Jalan yang
    // sudah ditandatangani -> statusnya "menunggu_konfirmasi" -> akun approval
    // (DPA/Kapten/Kepala Cabang) atau admin memeriksa lalu meng-approve -> baru
    // berstatus "selesai" (PR/PO terkait diarsipkan ke Draft seperti biasa).
    public function up(): void
    {
        DB::statement("ALTER TABLE goods_deliveries MODIFY status ENUM(
            'dikirim_ke_kapal',
            'menunggu_konfirmasi',
            'selesai'
        ) NOT NULL DEFAULT 'dikirim_ke_kapal'");

        Schema::table('goods_deliveries', function (Blueprint $table) {
            $table->foreignId('diupload_oleh')->nullable()->after('surat_jalan_path')->constrained('users')->nullOnDelete();
            $table->timestamp('diupload_at')->nullable()->after('diupload_oleh');
            $table->foreignId('disetujui_oleh')->nullable()->after('diterima_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('goods_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('diupload_oleh');
            $table->dropColumn('diupload_at');
            $table->dropConstrainedForeignId('disetujui_oleh');
        });

        DB::statement("ALTER TABLE goods_deliveries MODIFY status ENUM(
            'dikirim_ke_kapal',
            'selesai'
        ) NOT NULL DEFAULT 'dikirim_ke_kapal'");
    }
};
