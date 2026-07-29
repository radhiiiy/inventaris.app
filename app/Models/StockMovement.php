<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = ['stock_id', 'tipe', 'qty', 'referensi_type', 'referensi_id', 'keterangan'];

    public function stock()
    {
        return $this->belongsTo(Stock::class);
    }
}
