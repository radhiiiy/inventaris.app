<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PurchaseRequest extends Model
{
    protected $fillable = ['kode', 'user_id', 'kapal', 'departemen', 'keterangan', 'status', 'submitted_at', 'draft_at', 'alasan_tolak', 'ditolak_oleh', 'ditolak_at'];

    protected $casts = [
        'submitted_at' => 'datetime',
        'draft_at' => 'datetime',
        'ditolak_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($pr) {
            if (empty($pr->kode)) {
                $pr->kode = 'PR-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
            }
        });

        // Setiap PR baru otomatis butuh approval dari 3 pihak: DPA, Kapten, Kepala Cabang.
        static::created(function ($pr) {
            foreach (['dpa', 'kapten', 'kepala_cabang'] as $role) {
                $pr->approvals()->create(['role' => $role, 'status' => 'menunggu']);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function goodsDeliveries()
    {
        return $this->hasMany(GoodsDelivery::class);
    }

    public function ditolakOleh()
    {
        return $this->belongsTo(User::class, 'ditolak_oleh');
    }

    public function approvals()
    {
        return $this->hasMany(PurchaseRequestApproval::class);
    }

    // Semua PO baru boleh dibuat dari PR ini kalau ketiga approval (DPA, Kapten, Kepala Cabang)
    // sudah "disetujui".
    public function isFullyApproved(): bool
    {
        return $this->approvals->count() === 3
            && $this->approvals->every(fn ($a) => $a->status === 'disetujui');
    }

    public function adaApprovalDitolak(): bool
    {
        return $this->approvals->contains(fn ($a) => $a->status === 'ditolak');
    }

    // PR ditolak TOTAL kalau ketiga approval (DPA, Kapten, Kepala Cabang) menolak.
    // Ini yang mengunci PR (tidak bisa diproses lagi, hanya bisa dihapus) - bukan cukup
    // satu approval saja yang menolak.
    public function semuaApprovalDitolak(): bool
    {
        return $this->approvals->count() === 3
            && $this->approvals->every(fn ($a) => $a->status === 'ditolak');
    }

    public function approvalUntukRole(string $role)
    {
        return $this->approvals->firstWhere('role', $role);
    }

    // Ringkasan progres approval, misal "1/3 disetujui"
    public function ringkasanApproval(): string
    {
        $disetujui = $this->approvals->where('status', 'disetujui')->count();
        return "{$disetujui}/3 disetujui";
    }

    // Label departemen untuk ditampilkan di cetak PDF, misal "DEK" atau "MESIN".
    public function departemenLabel(): string
    {
        return match ($this->departemen) {
            'dek' => 'DEK',
            'mesin' => 'MESIN',
            default => '-',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'menunggu_diproses' => 'Menunggu Diproses',
            'diproses' => 'Diproses',
            'selesai' => 'Selesai',
            'draft' => 'Selesai (Draft/Arsip)',
            'ditolak' => 'Ditolak',
            default => $this->status,
        };
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'menunggu_diproses' => 'secondary',
            'diproses' => 'warning',
            'selesai' => 'success',
            'draft' => 'dark',
            'ditolak' => 'danger',
            default => 'light',
        };
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isDitolak(): bool
    {
        return $this->status === 'ditolak';
    }

    // FITUR DRAFT SEBELUM UPLOAD: PR yang baru dibuat mula-mula tersimpan sebagai draft
    // formulir (belum diupload). Selama masih draft, PR ini hanya terlihat & bisa diedit
    // oleh pembuatnya sendiri (atau admin) - approval maupun eksekutor gudang belum bisa
    // melihatnya sama sekali. Begitu diupload, PR baru masuk ke alur approval/eksekusi.
    public function isBelumDiupload(): bool
    {
        return is_null($this->submitted_at);
    }

    public function sudahDiupload(): bool
    {
        return !$this->isBelumDiupload();
    }

    // PR hanya bisa diedit / diupload selama masih draft (belum diupload)
    public function bisaDiedit(): bool
    {
        return $this->isBelumDiupload();
    }

    // PR yang sudah diupload (masuk ke alur approval/eksekusi) - dipakai untuk
    // menyembunyikan draft dari akun approval & eksekutor gudang.
    public function scopeTerkirim($query)
    {
        return $query->whereNotNull('submitted_at');
    }

    // PR hanya boleh dihapus kalau SUDAH terkunci (ditolak oleh salah satu approval - lihat
    // rejectApproval()) - dan belum sempat punya PO terkait (jaga integritas data alur, walau
    // secara alur normal PO memang tidak bisa dibuat sebelum PR disetujui penuh).
    public function bisaDihapus(): bool
    {
        return $this->isDitolak() && $this->purchaseOrders()->count() === 0;
    }

    // PR yang masih berjalan (belum diarsipkan ke Draft)
    public function scopeAktif($query)
    {
        return $query->where('status', '!=', 'draft');
    }

    // PR yang sudah diarsipkan ke Draft (barang telah dikonfirmasi sampai di kapal)
    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    // Pencarian PR berdasarkan nama kapal atau kode PR
    public function scopeCari($query, ?string $keyword)
    {
        if (!$keyword) {
            return $query;
        }

        // Escape wildcard LIKE (% dan _) supaya input user dicari apa adanya.
        $keyword = addcslashes($keyword, '%_\\');

        return $query->where(function ($q) use ($keyword) {
            $q->where('kapal', 'like', "%{$keyword}%")
                ->orWhere('kode', 'like', "%{$keyword}%");
        });
    }

    // PR yang masih mungkin diputuskan approver: sudah diupload dan belum ditolak / diarsipkan.
    public function scopeBisaDiputuskan($query)
    {
        return $query->terkirim()->whereNotIn('status', ['draft', 'ditolak']);
    }

    // Item PR yang belum ditangani sama sekali (belum dikirim dari stok, belum masuk PO).
    public function itemsBelumDiproses()
    {
        return $this->items->whereNull('sumber')->values();
    }

    // PR siap/masih bisa diproses gudang: sudah diupload, tidak ditolak/diarsipkan, dan masih ada
    // item yang belum ditangani. Dipakai untuk menampilkan aksi "Kirim Langsung" / "Buat PO"
    // sehingga PR campuran (sebagian dari stok, sisanya lewat PO) tetap bisa dilanjutkan.
    public function bisaDiproses(): bool
    {
        return $this->sudahDiupload()
            && !$this->isDraft()
            && !$this->isDitolak()
            && in_array($this->status, ['menunggu_diproses', 'diproses'], true)
            && $this->itemsBelumDiproses()->isNotEmpty();
    }

    // Sudah ada PO atau pengiriman yang dibuat dari PR ini (keputusan approval tidak boleh diubah lagi).
    public function sudahAdaProses(): bool
    {
        return $this->purchaseOrders()->exists() || $this->goodsDeliveries()->exists();
    }

    // Semua PO dari PR ini sudah lengkap terkirim & diarsipkan (draft),
    // dan semua pengiriman langsung dari stok gudang (tanpa PO) sudah dikonfirmasi selesai.
    // Ini dipakai untuk menentukan PR benar-benar SELESAI (diarsipkan ke Draft/Laporan) -
    // butuh konfirmasi kapal juga, bukan cuma sekadar sudah dikirim.
    public function isSemuaLengkap(): bool
    {
        // PR yang belum punya PO maupun pengiriman sama sekali (baru dibuat) TIDAK boleh dianggap
        // lengkap - every() pada koleksi kosong selalu true, jadi perlu dijaga di sini secara eksplisit.
        if ($this->purchaseOrders->isEmpty() && $this->goodsDeliveries->isEmpty()) {
            return false;
        }

        $posLengkap = $this->purchaseOrders->every(fn ($po) => $po->isDraft());

        $langsungLengkap = $this->goodsDeliveries
            ->whereNull('purchase_order_id')
            ->every(fn ($gd) => $gd->status === 'selesai');

        return $posLengkap && $langsungLengkap;
    }

    // Semua barang di PR ini SUDAH terkirim ke kapal - baik lewat Purchase Order (qty_terkirim
    // sudah penuh di semua PO terkait) maupun lewat "Kirim Langsung dari Stok Gudang".
    // BEDA dengan isSemuaLengkap(): method ini TIDAK mensyaratkan surat jalan sudah dikonfirmasi
    // diterima kapal - hanya mensyaratkan barangnya sudah benar-benar dikirim semua.
    //
    // Dipakai untuk dua hal:
    // 1) Menentukan apakah tombol "Konfirmasi Diterima Kapal" boleh dipakai - konfirmasi baru
    //    boleh dilakukan setelah SELURUH barang di PR ini terkirim, bukan baru sebagian.
    // 2) Menentukan reminder PR - begitu semua barang sudah terkirim, reminder "belum lengkap"
    //    berhenti muncul (tinggal menunggu konfirmasi kapal, bukan lagi dianggap belum lengkap).
    public function semuaBarangSudahTerkirim(): bool
    {
        if ($this->items->isEmpty()) {
            return false;
        }

        // Total qty yang sudah terkirim ke kapal per nama barang + part number, digabung dari
        // seluruh Purchase Order yang terkait PR ini (bisa lebih dari satu PO / lebih dari satu
        // vendor). Dikunci dengan part number juga karena beberapa item PR bisa punya nama yang
        // sama tapi part number berbeda (part number boleh kosong) - kalau hanya dikunci nama,
        // qty terkirim salah satu barang bisa "dipinjam" untuk barang lain yang kebetulan sama nama.
        $terkirimPerNama = [];
        foreach ($this->purchaseOrders as $po) {
            foreach ($po->items as $item) {
                $key = Stock::kunciBarang($item->nama_barang, $item->part_number);
                $terkirimPerNama[$key] = ($terkirimPerNama[$key] ?? 0) + min($item->qty_terkirim, $item->qty);
            }
        }

        foreach ($this->items as $prItem) {
            // Barang yang dikirim langsung dari stok gudang selalu terkirim sekaligus (tidak parsial).
            if ($prItem->sumber === 'stok_gudang') {
                continue;
            }

            $key = Stock::kunciBarang($prItem->nama_barang, $prItem->part_number);
            if (($terkirimPerNama[$key] ?? 0) < $prItem->qty) {
                return false;
            }
        }

        return true;
    }

    // PR ini butuh reminder: prosesnya sudah berjalan (diproses) tapi barang belum lengkap semua
    // terkirim ke kapal. Begitu semua barang sudah terkirim, reminder berhenti - walaupun
    // konfirmasi "sampai di kapal" masih menunggu (itu bukan lagi tanda "belum lengkap").
    public function butuhReminder(): bool
    {
        return $this->status === 'diproses' && !$this->semuaBarangSudahTerkirim();
    }
}
