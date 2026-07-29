<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Setiap PR punya 3 baris approval: dpa, kapten, kepala_cabang.
    // PO baru boleh dibuat dari PR ini kalau ketiganya berstatus 'disetujui'.
    public function up(): void
    {
        Schema::create('purchase_request_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['dpa', 'kapten', 'kepala_cabang']);
            $table->enum('status', ['menunggu', 'disetujui', 'ditolak'])->default('menunggu');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('User yang melakukan approve/reject');
            $table->text('catatan')->nullable();
            $table->timestamp('diputuskan_at')->nullable();
            $table->timestamps();

            $table->unique(['purchase_request_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_approvals');
    }
};
