<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PurchaseOrder extends Model
{
    protected $fillable = ['kode', 'purchase_request_id', 'vendor_id', 'dibuat_oleh', 'status', 'catatan', 'draft_at'];

    protected $casts = [
        'draft_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($po) {
            if (empty($po->kode)) {
                $po->kode = 'PO-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
            }
        });
    }

    public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function goodsReceipt()
    {
        return $this->hasOne(GoodsReceipt::class);
    }

    public function goodsReceipts()
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function goodsDeliveries()
    {
        return $this->hasMany(GoodsDelivery::class);
    }

    // Ada item di PO ini yang masih menunggu vendor (belum ditentukan)
    public function adaItemPendingVendor(): bool
    {
        return $this->items->contains(fn ($item) => $item->isPendingVendor());
    }

    // Ada item (yang sudah ada vendornya) yang sudah sampai gudang dan siap dikirim ke kapal sekarang
    public function adaItemSiapDikirim(): bool
    {
        return $this->items->contains(fn ($item) => $item->siapDikirim() > 0);
    }

    // Item-item di PO ini yang SUDAH ada vendornya - inilah yang boleh dicetak ke PDF & diproses
    // lebih lanjut (barang masuk gudang, kirim ke kapal). Item yang masih pending vendor tidak
    // ikut karena PO/dokumen resmi tidak bisa dikirim ke vendor yang belum ditentukan.
    public function itemsSudahAdaVendor()
    {
        return $this->items->whereNotNull('vendor_id');
    }

    // Item-item di PO ini yang masih menunggu vendor (belum bisa dicetak / diproses lebih lanjut,
    // menyusul nanti di PO yang sama begitu vendornya ditentukan)
    public function itemsPendingVendor()
    {
        return $this->items->whereNull('vendor_id');
    }

    // Nama-nama vendor unik dari item PO ini (satu PO bisa berisi barang dari beberapa vendor).
    public function vendorNames(): string
    {
        $names = $this->items->pluck('vendor.nama')->filter()->unique()->values();

        if ($names->isEmpty()) {
            return $this->vendor->nama ?? 'Menunggu Vendor (Pending)';
        }

        return $names->implode(', ');
    }

    // PO ini berisi barang dari lebih dari satu vendor
    public function isMultiVendor(): bool
    {
        return $this->items->pluck('vendor_id')->filter()->unique()->count() > 1;
    }

    // Semua item PO ini sudah lengkap terkirim ke kapal (qty_terkirim = qty pesanan)
    public function sudahLengkapTerkirim(): bool
    {
        if ($this->items->isEmpty()) {
            return false;
        }

        return $this->items->every(fn ($item) => $item->sudahLengkapTerkirim());
    }

    // Masih ada surat jalan yang sudah dikirim tapi belum diapprove konfirmasi diterima kapal
    // (baik yang belum diupload Surat Jalannya sama sekali, maupun yang sudah diupload tapi
    // masih menunggu approval).
    public function adaPengirimanBelumDikonfirmasi(): bool
    {
        return $this->goodsDeliveries->contains(fn ($gd) => in_array($gd->status, ['dikirim_ke_kapal', 'menunggu_konfirmasi']));
    }

    // PO ini butuh reminder (perlu perhatian): ada item yang masih menunggu vendor,
    // atau prosesnya sudah mulai berjalan (sudah ada yang diterima gudang / dikirim ke kapal)
    // tapi belum lengkap semua barangnya terkirim.
    //
    // CATATAN PERBAIKAN: kalau semua barang SUDAH lengkap terkirim ke kapal, PO ini TIDAK lagi
    // dianggap "butuh reminder" walaupun surat jalannya belum dikonfirmasi diterima kapal.
    // Menunggu konfirmasi kapal bukan berarti barangnya belum lengkap (itu cuma langkah
    // administratif terakhir), jadi tidak boleh lagi ditandai dengan badge "Belum Lengkap".
    public function butuhReminder(): bool
    {
        if (!$this->dariPR() || $this->isDraft()) {
            return false;
        }

        if ($this->adaItemPendingVendor()) {
            return true;
        }

        $sudahMulaiBerjalan = $this->items->contains(fn ($item) => $item->qty_diterima > 0 || $item->qty_terkirim > 0);

        return $sudahMulaiBerjalan && !$this->sudahLengkapTerkirim();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'dibuat' => 'PO Dibuat',
            'diterima_vendor' => 'Diterima Vendor',
            'diproses_vendor' => 'Diproses Vendor',
            'dikirim_ke_gudang' => 'Dikirim ke Gudang',
            'barang_diterima' => 'Barang Diterima',
            'dikirim_ke_kapal' => 'Dikirim ke Kapal',
            'draft' => 'Draft (Arsip)',
            default => $this->status,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'dibuat' => 'secondary',
            'diterima_vendor' => 'info',
            'diproses_vendor' => 'warning',
            'dikirim_ke_gudang' => 'primary',
            'barang_diterima' => 'success',
            'dikirim_ke_kapal' => 'primary',
            'draft' => 'dark',
            default => 'light',
        };
    }

    // urutan status untuk tombol "next" (hanya tahap sebelum barang masuk gudang)
    public static function nextStatus(string $status): ?string
    {
        return match ($status) {
            'dibuat' => 'diterima_vendor',
            'diterima_vendor' => 'diproses_vendor',
            'diproses_vendor' => 'dikirim_ke_gudang',
            default => null,
        };
    }

    // Kebalikan dari nextStatus() - dipakai tombol "Kembalikan Status" kalau salah pencet.
    // Hanya bisa mundur selama belum ada barang yang benar-benar diterima gudang (goods receipt),
    // supaya data barang masuk tidak jadi tidak konsisten dengan status PO.
    public static function previousStatus(string $status): ?string
    {
        return match ($status) {
            'diterima_vendor' => 'dibuat',
            'diproses_vendor' => 'diterima_vendor',
            'dikirim_ke_gudang' => 'diproses_vendor',
            default => null,
        };
    }

    // Boleh di-revert selama belum ada barang yang sudah diterima gudang untuk PO ini.
    public function bisaDiRevertStatus(): bool
    {
        if (!static::previousStatus($this->status)) {
            return false;
        }

        return $this->goodsReceipts()->count() === 0;
    }

    // Barang hanya boleh diterima gudang setelah PO berstatus "dikirim ke gudang" (atau sesudahnya,
    // untuk penerimaan sebagian / susulan) dan masih ada sisa barang yang belum diterima.
    public function bisaTerimaBarang(): bool
    {
        if (!in_array($this->status, ['dikirim_ke_gudang', 'barang_diterima', 'dikirim_ke_kapal'], true)) {
            return false;
        }

        return $this->items->contains(fn ($i) => !$i->isPendingVendor() && $i->sisaDiterima() > 0);
    }

    // PO tanpa PR = dibuat langsung untuk mengisi stok gudang (bukan pesanan dek/kapal)
    public function dariPR(): bool
    {
        return !is_null($this->purchase_request_id);
    }

    public function asalLabel(): string
    {
        return $this->dariPR() ? $this->purchaseRequest->kode : 'Langsung (Tanpa PR)';
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function scopeAktif($query)
    {
        return $query->where('status', '!=', 'draft');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }
}
