<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseRequestItem extends Model
{
    protected $fillable = ['purchase_request_id', 'nama_barang', 'part_number', 'kode_barang_dikapal', 'qty', 'satuan', 'keterangan', 'sumber'];

    // Part number boleh kosong - samakan '' jadi null supaya konsisten dipakai untuk
    // mencocokkan barang (nama_barang yang sama bisa punya part number yang berbeda).
    public function setPartNumberAttribute($value): void
    {
        $this->attributes['part_number'] = Stock::normalizePartNumber($value);
    }

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }
}
