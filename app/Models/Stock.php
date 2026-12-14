<?php

namespace App\Models;

use App\Exceptions\StokTidakCukupException;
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

    // Kunci pembanding nama barang + part number yang TIDAK peka huruf besar/kecil dan spasi -
    // sama seperti perilaku pencarian MySQL (collation _ci), supaya pencocokan di PHP
    // (mis. peta stok, hitung barang terkirim) konsisten dengan pencocokan di database.
    public static function kunciBarang(?string $namaBarang, ?string $partNumber): string
    {
        return mb_strtolower(trim((string) $namaBarang)) . '|' . mb_strtolower(trim((string) $partNumber));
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

    // Pengurangan stok bersifat atomik: baris hanya berkurang kalau qty masih mencukupi
    // (UPDATE ... WHERE qty >= :qty), sehingga aman dari klik ganda / request bersamaan dan
    // tidak pernah menembus batas 0. Kalau tidak cukup, dilempar StokTidakCukupException.
    public function kurangi(int $qty, ?string $refType = null, ?int $refId = null, ?string $ket = null): void
    {
        $berhasil = static::whereKey($this->getKey())->where('qty', '>=', $qty)->decrement('qty', $qty);

        if ($berhasil === 0) {
            $tersedia = (int) (static::whereKey($this->getKey())->value('qty') ?? 0);
            throw new StokTidakCukupException($this->nama_barang, $tersedia, $qty);
        }

        $this->refresh();
        $this->movements()->create([
            'tipe' => 'keluar',
            'qty' => $qty,
            'referensi_type' => $refType,
            'referensi_id' => $refId,
            'keterangan' => $ket,
        ]);
    }

    // Koreksi stok manual (stock opname) - selisihnya dicatat sebagai pergerakan stok
    // supaya riwayat/kartu stok selalu cocok dengan angka stok saat ini.
    public function sesuaikan(int $qtyBaru, ?string $ket = null): void
    {
        $selisih = $qtyBaru - (int) $this->qty;
        if ($selisih === 0) {
            return;
        }

        $this->update(['qty' => $qtyBaru]);
        $this->movements()->create([
            'tipe' => $selisih > 0 ? 'masuk' : 'keluar',
            'qty' => abs($selisih),
            'referensi_type' => 'penyesuaian',
            'referensi_id' => null,
            'keterangan' => $ket ?? 'Penyesuaian stok manual oleh admin',
        ]);
    }
}
