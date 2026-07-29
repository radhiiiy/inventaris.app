<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatusLog extends Model
{
    protected $fillable = [
        'loggable_type', 'loggable_id', 'status_dari', 'status_ke', 'aksi', 'user_id', 'catatan',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Catat satu baris riwayat status. Dipanggil setiap kali status PR/PO/Goods Delivery berubah,
    // baik maju (aksi normal) maupun revert (undo karena salah pencet).
    public static function catat(string $modelClass, int $id, ?string $dari, string $ke, string $aksi = 'maju', ?string $catatan = null): self
    {
        return static::create([
            'loggable_type' => $modelClass,
            'loggable_id' => $id,
            'status_dari' => $dari,
            'status_ke' => $ke,
            'aksi' => $aksi,
            'user_id' => auth()->id(),
            'catatan' => $catatan,
        ]);
    }

    // Ambil log terakhir (untuk tahu status sebelumnya, dipakai tombol "Kembalikan Status")
    public static function terakhir(string $modelClass, int $id)
    {
        return static::where('loggable_type', $modelClass)
            ->where('loggable_id', $id)
            ->latest('id')
            ->first();
    }
}
