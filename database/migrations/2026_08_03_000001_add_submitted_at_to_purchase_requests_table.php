<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Fitur "Draft sebelum Upload": PR yang baru dibuat tersimpan sebagai draft dulu
    // (bisa diedit bebas oleh pembuatnya) dan BELUM terlihat oleh approval/eksekutor
    // gudang. submitted_at masih null = draft. Begitu pembuat PR yakin dan menekan
    // tombol "Upload", submitted_at diisi now() dan PR baru muncul bagi yang
    // mengeksekusi (approval, admin/logistik/gudang).
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('submitted_at');
        });
    }
};
