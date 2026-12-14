<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar saat stok gudang tidak cukup untuk dikurangi. Ditangkap secara global
 * (bootstrap/app.php) dan ditampilkan ke user sebagai pesan error biasa -
 * transaksi database yang sedang berjalan otomatis di-rollback.
 */
class StokTidakCukupException extends RuntimeException
{
    public function __construct(public string $namaBarang, public int $tersedia, public int $dibutuhkan)
    {
        parent::__construct(
            "Stok gudang \"{$namaBarang}\" tidak cukup (tersedia {$tersedia}, dibutuhkan {$dibutuhkan}). "
            . 'Periksa halaman Gudang, atau terima barang / sesuaikan stok terlebih dahulu.'
        );
    }
}
