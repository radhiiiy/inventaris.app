<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    protected $fillable = ['purchase_order_id', 'vendor_id', 'dicetak_at', 'nama_barang', 'part_number', 'qty', 'qty_terkirim', 'qty_diterima', 'satuan', 'harga_satuan', 'keterangan'];

    protected $casts = [
        'dicetak_at' => 'datetime',
    ];

    // Part number boleh kosong - samakan '' jadi null supaya konsisten dipakai untuk
    // mencocokkan barang (nama_barang yang sama bisa punya part number yang berbeda).
    public function setPartNumberAttribute($value): void
    {
        $this->attributes['part_number'] = Stock::normalizePartNumber($value);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function goodsDeliveryItems()
    {
        return $this->hasMany(GoodsDeliveryItem::class);
    }

    public function goodsReceiptItems()
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    // Item ini belum ada vendornya (masih pending, menunggu ditentukan)
    public function isPendingVendor(): bool
    {
        return is_null($this->vendor_id);
    }

    // Item ini sudah pernah ikut tercetak di dokumen PDF PO sebelumnya
    public function sudahDicetak(): bool
    {
        return !is_null($this->dicetak_at);
    }

    // Sisa qty yang belum diterima dari vendor ke gudang
    public function sisaDiterima(): int
    {
        return max(0, $this->qty - $this->qty_diterima);
    }

    public function sudahLengkapDiterima(): bool
    {
        return $this->qty_diterima >= $this->qty;
    }

    // Qty yang sudah ada di gudang tapi belum dikirim ke kapal - inilah yang siap dikirim sekarang
    public function siapDikirim(): int
    {
        return max(0, min($this->qty, $this->qty_diterima) - $this->qty_terkirim);
    }

    // Sisa qty yang belum dikirim ke kapal untuk item ini
    public function sisaQty(): int
    {
        return max(0, $this->qty - $this->qty_terkirim);
    }

    // Item ini sudah lengkap terkirim (walau belum tentu sudah dikonfirmasi diterima kapal)
    public function sudahLengkapTerkirim(): bool
    {
        return $this->qty_terkirim >= $this->qty;
    }
}
