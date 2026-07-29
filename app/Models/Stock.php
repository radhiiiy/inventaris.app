<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    protected $fillable = ['nama_barang', 'part_number', 'kode_barang_dikapal', 'satuan', 'qty'];

    // Part number boleh kosong. Samakan '' jadi null supaya konsisten di seluruh
    // aplikasi (form kosong, whitespace saja, dsb tetap dianggap "tidak ada part number").
    public function setPartNumberAttribute($value): void
    {
        $this->attributes['part_number'] = static::normalizePartNumber($value);
    }

    public static function normalizePartNumber(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    // Barang dengan nama_barang yang sama TAPI part_number berbeda dianggap barang
    // yang berbeda (banyak nama barang yang memang sama, part number yang membedakan).
    // Kalau part_number sama-sama kosong pada nama yang sama, dianggap barang yang sama.
    public static function queryUntuk(string $namaBarang, ?string $partNumber)
    {
        return static::where('nama_barang', $namaBarang)
            ->where('part_number', static::normalizePartNumber($partNumber));
    }

    public static function cari(string $namaBarang, ?string $partNumber)
    {
        return static::queryUntuk($namaBarang, $partNumber)->first();
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function tambah(int $qty, ?string $refType = null, ?int $refId = null, ?string $ket = null): void
    {
        $this->increment('qty', $qty);
        $this->movements()->create([
            'tipe' => 'masuk',
            'qty' => $qty,
            'referensi_type' => $refType,
            'referensi_id' => $refId,
            'keterangan' => $ket,
        ]);
    }

    public function kurangi(int $qty, ?string $refType = null, ?int $refId = null, ?string $ket = null): void
    {
        $this->decrement('qty', $qty);
        $this->movements()->create([
            'tipe' => 'keluar',
            'qty' => $qty,
            'referensi_type' => $refType,
            'referensi_id' => $refId,
            'keterangan' => $ket,
        ]);
    }
}
