<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class GoodsReceipt extends Model
{
    protected $fillable = ['kode', 'purchase_order_id', 'diterima_oleh', 'tanggal_terima', 'berita_acara_path', 'catatan'];

    protected static function booted()
    {
        static::creating(function ($gr) {
            if (empty($gr->kode)) {
                $gr->kode = 'BM-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
            }
        });
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function items()
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function penerima()
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }
}
