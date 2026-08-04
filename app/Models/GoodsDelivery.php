<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class GoodsDelivery extends Model
{
    protected $fillable = [
        'kode', 'purchase_request_id', 'purchase_order_id', 'dikirim_oleh', 'tanggal_kirim',
        'surat_jalan_path', 'status', 'diupload_oleh', 'diupload_at', 'diterima_at', 'disetujui_oleh',
    ];

    protected $casts = [
        'diupload_at' => 'datetime',
        'diterima_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($gd) {
            if (empty($gd->kode)) {
                $gd->kode = 'BK-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
            }
        });
    }

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function pengirim()
    {
        return $this->belongsTo(User::class, 'dikirim_oleh');
    }

    public function pengupload()
    {
        return $this->belongsTo(User::class, 'diupload_oleh');
    }

    public function penyetuju()
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    public function items()
    {
        return $this->hasMany(GoodsDeliveryItem::class);
    }

    public function returns()
    {
        return $this->hasMany(GoodsReturn::class);
    }

    // Boleh lapor retur (barang lebih) hanya setelah surat jalan ini dikonfirmasi diterima kapal
    public function bisaLaporRetur(): bool
    {
        return $this->status === 'selesai';
    }

    // Surat Jalan bertanda tangan sudah diupload pembuat PR, menunggu approval
    public function menungguKonfirmasi(): bool
    {
        return $this->status === 'menunggu_konfirmasi';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'dikirim_ke_kapal' => 'Dikirim ke Kapal',
            'menunggu_konfirmasi' => 'Menunggu Approval Konfirmasi',
            'selesai' => 'Selesai (Diterima Kapal)',
            default => $this->status,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'dikirim_ke_kapal' => 'primary',
            'menunggu_konfirmasi' => 'warning',
            'selesai' => 'success',
            default => 'light',
        };
    }
}
