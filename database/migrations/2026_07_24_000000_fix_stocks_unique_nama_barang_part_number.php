<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // PERBAIKAN: sebelumnya kolom nama_barang di tabel stocks unik sendirian, padahal
    // di lapangan banyak barang yang NAMANYA sama tapi PART NUMBER-nya berbeda (part
    // number boleh kosong). Akibatnya barang kedua dengan nama yang sama gagal
    // disimpan sebagai baris stok terpisah / malah ikut menumpuk ke baris pertama.
    // Sekarang yang unik adalah kombinasi (nama_barang, part_number).
    public function up(): void
    {
        // Normalisasi dulu: part_number kosong ('') disamakan jadi NULL, supaya
        // konsisten dengan validasi & pencarian yang menganggap part number boleh kosong.
        // (Tidak perlu gabungkan baris duplikat - constraint unik lama pada nama_barang
        // saja membuat duplikat nama_barang mustahil ada sebelum migrasi ini.)
        DB::table('stocks')->where('part_number', '')->update(['part_number' => null]);

        Schema::table('stocks', function (Blueprint $table) {
            $table->dropUnique('stocks_nama_barang_unique');
            $table->unique(['nama_barang', 'part_number']);
        });
    }

    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            $table->dropUnique(['nama_barang', 'part_number']);
            $table->unique('nama_barang');
        });
    }
};
