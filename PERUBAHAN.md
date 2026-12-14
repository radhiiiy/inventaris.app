# Ringkasan Perbaikan & Optimasi

## Setelah mengekstrak
1. `composer install` lalu `npm install && npm run build` (JS layout berubah).
2. Tidak ada migrasi baru; database lama tetap dipakai.
3. Tes: buat database `kapal_procurement_test`, lalu `php artisan test` (phpunit.xml kini memakai MySQL). 26 tes alur bisnis ada di `tests/Feature`.
4. Opsional: isi `VITE_HMR_HOST=IP-PC-Anda` di `.env` bila membuka dev server dari perangkat lain.
5. Produksi: ganti password akun default dan set `APP_DEBUG=false`.

## Bug diperbaiki
- Kirim langsung tanpa stok membuat surat jalan hantu; klik ganda mengurangi stok dua kali.
- Stok kurang saat kirim ke kapal: kini pesan jelas (dulu 500). Pengurangan stok atomik (`Stock::kurangi`).
- Koreksi qty admin menghapus part number; kini tercatat sebagai pergerakan stok.
- Undo kirim langsung/kirim ke kapal: sumber item PR, status PR, dan status PO dikembalikan benar.
- Penerimaan sebagian tidak bisa dilanjutkan dari UI; penerimaan susulan tidak lagi menimpa status.
- PR campuran (sebagian dari stok, sisa lewat PO) kini bisa dilanjutkan; PO ganda untuk item sama ditolak.
- Revert approval membuka PR yang masih ditolak approver lain; approve PR draft; revert setelah PO dibuat.
- Vendor berbeda huruf besar/kecil menghasilkan PO terpisah.
- Retur/konfirmasi: rawan klik ganda; batal retur bisa membuat stok minus.
- Laporan membocorkan draft PR; dashboard approver menghitung PR ditolak.
- Barang kembar di PR dihitung ganda; input terlalu besar menyebabkan 500; file berita acara yatim.
- Seeder error saat diulang; login tanpa pembatasan percobaan.

## Fitur dioptimalkan
Kartu stok, filter & ekspor CSV stok, edit/cari vendor, filter tanggal laporan + tab tetap aktif,
dropdown status PO, total harga PO, part number & stok nyata di form, auto-isi item PO dari PR,
kartu "perlu tindakan" di dashboard, kunci tombol submit anti klik ganda, label role rapi.
