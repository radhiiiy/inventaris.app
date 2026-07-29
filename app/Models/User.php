<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'kapal'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime'];
    }

    public function isAdmin(): bool { return $this->role === 'admin'; }
    public function isDek(): bool { return $this->role === 'dek'; }
    public function isLogistik(): bool { return $this->role === 'logistik'; }
    public function isGudang(): bool { return $this->role === 'gudang'; }
    public function isDpa(): bool { return $this->role === 'dpa'; }
    public function isKapten(): bool { return $this->role === 'kapten'; }
    public function isKepalaCabang(): bool { return $this->role === 'kepala_cabang'; }

    // admin, logistik, gudang semuanya bisa "eksekusi" alur gudang
    public function canExecuteWarehouseFlow(): bool
    {
        return in_array($this->role, ['admin', 'logistik', 'gudang']);
    }

    public function canCreatePR(): bool
    {
        return in_array($this->role, ['admin', 'dek']);
    }

    // 3 role approval PR: DPA, Kapten, Kepala Cabang
    public function roleApproval(): ?string
    {
        return in_array($this->role, ['dpa', 'kapten', 'kepala_cabang']) ? $this->role : null;
    }

    public function isApprover(): bool
    {
        return $this->roleApproval() !== null;
    }

    // Admin, logistik, gudang boleh "revert" (kembalikan) status kalau salah pencet aksi
    public function canRevertStatus(): bool
    {
        return in_array($this->role, ['admin', 'logistik', 'gudang']);
    }

    // Undo/ubah khusus untuk aksi "Konfirmasi Diterima Kapal" - hanya akun
    // Dek (yang di kapal, paling tahu kondisi barang) dan Admin yang boleh
    // membatalkan konfirmasi ini kalau salah pencet. Logistik/gudang TIDAK
    // termasuk di sini (beda dengan canRevertStatus() di atas).
    public function canRevertKonfirmasiTerima(): bool
    {
        return in_array($this->role, ['admin', 'dek']);
    }

    // Yang boleh melaporkan retur barang lebih: akun dek (di kapal) & admin
    public function canReportReturn(): bool
    {
        return in_array($this->role, ['dek', 'admin']);
    }

    // Yang boleh konfirmasi "Barang Sampai di Kapal": akun dek (di kapal) & admin
    public function canConfirmDiterimaKapal(): bool
    {
        return in_array($this->role, ['dek', 'admin']);
    }

    // Yang boleh menindaklanjuti/menutup retur: admin, logistik, gudang
    public function canProcessReturn(): bool
    {
        return in_array($this->role, ['admin', 'logistik', 'gudang']);
    }

    public function purchaseRequests()
    {
        return $this->hasMany(PurchaseRequest::class);
    }

    public function purchaseRequestApprovals()
    {
        return $this->hasMany(PurchaseRequestApproval::class);
    }
}
