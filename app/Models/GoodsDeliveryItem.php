<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsDeliveryItem extends Model
{
    protected $fillable = ['goods_delivery_id', 'purchase_order_item_id', 'nama_barang', 'part_number', 'qty', 'satuan'];

    public function setPartNumberAttribute($value): void
    {
        $this->attributes['part_number'] = Stock::normalizePartNumber($value);
    }

    public function goodsDelivery()
    {
        return $this->belongsTo(GoodsDelivery::class);
    }

    public function purchaseOrderItem()
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }
}
