<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseRequestApproval extends Model
{
    protected $fillable = [
        'purchase_request_id', 'role', 'status', 'user_id', 'catatan', 'diputuskan_at',
    ];

    protected $casts = [
        'diputuskan_at' => 'datetime',
    ];

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'dpa' => 'DPA',
            'kapten' => 'Kapten',
            'kepala_cabang' => 'Kepala Cabang',
            default => $this->role,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'menunggu' => 'secondary',
            'disetujui' => 'success',
            'ditolak' => 'danger',
            default => 'light',
        };
    }
}
