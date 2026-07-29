<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReturn extends Model
{
    protected $fillable = [
        'goods_delivery_id', 'goods_delivery_item_id', 'nama_barang', 'satuan', 'qty_lebih',
        'alasan', 'status', 'dilaporkan_oleh', 'ditindak_oleh', 'catatan_tindak_lanjut', 'selesai_at',
    ];

    protected $casts = [
        'selesai_at' => 'datetime',
    ];

    public function goodsDelivery()
    {
        return $this->belongsTo(GoodsDelivery::class);
    }

    public function goodsDeliveryItem()
    {
        return $this->belongsTo(GoodsDeliveryItem::class);
    }

    public function pelapor()
    {
        return $this->belongsTo(User::class, 'dilaporkan_oleh');
    }

    public function penindak()
    {
        return $this->belongsTo(User::class, 'ditindak_oleh');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'menunggu' => 'Menunggu Ditindaklanjuti',
            'diproses' => 'Diproses',
            'selesai' => 'Selesai',
            default => $this->status,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'menunggu' => 'warning',
            'diproses' => 'info',
            'selesai' => 'success',
            default => 'secondary',
        };
    }
}
