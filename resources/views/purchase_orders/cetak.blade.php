@extends('layouts.print')
@section('title', 'Cetak PO ' . $purchaseOrder->kode)

@php
    $backUrl = route('purchase-orders.show', $purchaseOrder);
    // $itemsDicetak & $itemsBatchLama dikirim dari controller: hanya barang batch baru (menyusul) yang
    // belum pernah tercetak sebelumnya yang ditampilkan di sini. Barang yang sudah tercetak di dokumen
    // sebelumnya tidak ikut lagi (lihat PurchaseOrderController::cetak()).
    $itemsPending = $purchaseOrder->itemsPendingVendor();
    $subtotal = $itemsDicetak->sum(fn($i) => $i->qty * $i->harga_satuan);
    $batchMultiVendor = $itemsDicetak->pluck('vendor_id')->filter()->unique()->count() > 1;
    $vendorNamesBatch = $itemsDicetak->pluck('vendor.nama')->filter()->unique()->implode(', ');
    $singleVendor = !$batchMultiVendor ? $itemsDicetak->first()?->vendor : null;
@endphp

{{-- Catatan: blok <style> ini mengasumsikan layouts.print punya @stack('styles') di <head>.
     Jika tidak ada, pindahkan blok @push ini menjadi <style> langsung di awal @section('content'). --}}

<style>
    @page {
        size: A4;
        margin: 10mm;
    }

    * {
        box-sizing: border-box;
    }

    body {
        font-family: Arial, Helvetica, sans-serif;
        color: #1a1a1a;
    }

    .po-wrap {
        max-width: 900px;
        margin: 40px auto;
        padding: 20px;
    }

    .po-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
    }

    .po-company {
        display: flex;
        gap: 15px;
    }

    .po-logo {
        width: 90px;
        height: 90px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 40px;
    }

    .po-company-info {
        display: flex;
        flex-direction: row;
    }

    .po-company-info img{
        width: 30%;
        height: 90%;
    }

    .po-company-info h1 {
        font-size: 20px;
        margin: 0 0 4px 0;
        font-weight: bold;
    }

    .po-company-info p {
        margin: 2px 0;
        font-size: 13px;
        line-height: 1.4;
    }

    .po-company-info .contact {
        margin-top: 8px;
    }

    .po-title {
        text-align: right;
    }

    .po-title h2 {
        font-size: 22px;
        margin: 0 0 20px 0;
        letter-spacing: 1px;
    }

    .po-title p {
        margin: 6px 0;
        font-size: 13px;
    }

    .po-title b {
        font-weight: bold;
    }

    .po-divider {
        border: none;
        border-top: 1px solid #999;
        margin: 30px 0;
    }

    .po-note {
        font-size: 12px;
        margin: 12px 0;
        padding: 8px 10px;
        border: 1px dashed #bbb;
        background: #fafafa;
    }

    table.po-items {
        width: 100%;
        border-collapse: collapse;
        margin-top: 10px;
        font-size: 13px;
    }

    table.po-items th,
    table.po-items td {
        border: 1px solid #999;
        padding: 10px;
        vertical-align: top;
    }

    table.po-items th {
        font-weight: bold;
        text-align: left;
    }

    table.po-items td.right,
    table.po-items th.right {
        text-align: right;
    }

    .po-totals {
        border-collapse: collapse;
        margin-top: -1px;
        margin-left: auto;
        font-size: 13px;
        width: 45%;
    }

    .po-totals td {
        border: 1px solid #999;
        padding: 8px 10px;
    }

    .po-totals td.label {
        width: 60%;
    }

    .po-totals td.value {
        text-align: right;
    }

    .po-totals tr.total-row td {
        font-weight: bold;
    }

    .po-signature {
        margin-top: 60px;
        display: flex;
        justify-content: space-between;
    }

    .po-sign-block {
        font-size: 14px;
    }

    .po-sign-line {
        margin-top: 100px;
        width: 220px;
        padding-top: 4px;
    }

    .po-sign-role {
        margin: 0;
        border-top: 1px solid #333;
        width: 220px;
        padding-top: 4px;
        margin-top: 40px;
    }

    .po-footnote {
        margin-top: 24px;
        font-size: 11px;
        color: #666;
    }
</style>


@section('content')
    <div class="po-wrap">

        <div class="po-header">
            <div class="po-company">
                <div class="po-company-info">
                    <img src=" {{ asset('images/logo.png') }}" alt="">
                    <div>
                        <h1>PT TRI SAKTI LAUTAN MAS</h1>
                        <p>Jln. Gatot Subroto No. 24 Banyuwangi</p>
                        <p>Indonesia - 68455</p>
                        <p class="contact">(0333) - 513 0040</p>
                        <p>Email: trimas.bwi@gmail.com</p>
                    </div>
                </div>
            </div>

            <div class="po-title">
                <h2>PURCHASE ORDER</h2>
                <p><b>Order Number : {{ $purchaseOrder->kode }} / {{ $purchaseOrder->created_at->format('M j, Y') }}</b></p>
                <p><b>To : {{ $vendorNamesBatch ?: '-' }}</b></p>
                <p>Alamat : {{ $singleVendor->alamat ?? '-' }}</p>
                <p>Kontak : {{ $singleVendor->kontak ?? '-' }}</p>
                <p><b>Shipboard : {{ $purchaseOrder->dariPR() ? $purchaseOrder->purchaseRequest->kapal : '-' }}</b></p>
                <p>Referensi PR : {{ $purchaseOrder->asalLabel() }}</p>
                <p>Dibuat Oleh : {{ $purchaseOrder->pembuat->name }}</p>
            </div>
        </div>

        <hr class="po-divider">

        @if ($batchMultiVendor)
            <div class="po-note">Catatan: dokumen ini berisi barang dari beberapa vendor berbeda. Vendor masing-masing barang
                tertera pada kolom "Vendor" di tabel di bawah.</div>
        @endif

        <table class="po-items">
            <thead>
                <tr>
                    <th>Part Number</th>
                    <th>Description</th>
                    <th>Vendor</th>
                    <th class="right">Quantity</th>
                    <th>Satuan</th>
                    <th class="right">Unit Price</th>
                    <th class="right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($itemsDicetak as $item)
                    <tr>
                        <td>{{ $item->part_number ?: '-' }}</td>
                        <td>{{ $item->nama_barang }}</td>
                        <td>{{ $item->vendor->nama ?? '-' }}</td>
                        <td class="right">{{ $item->qty }}</td>
                        <td>{{ $item->satuan }}</td>
                        <td class="right">Rp {{ number_format($item->harga_satuan, 0, ',', '.') }}</td>
                        <td class="right">Rp {{ number_format($item->qty * $item->harga_satuan, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($itemsPending->isNotEmpty())
            <div class="po-note">
                Catatan: Ada {{ $itemsPending->count() }} barang lain pada PO ini yang belum ditentukan vendornya
                ({{ $itemsPending->pluck('nama_barang')->implode(', ') }}), sehingga belum dicetak di dokumen ini.
                Barang tersebut akan menyusul diproses pada PO yang sama ini setelah vendornya ditentukan.
            </div>
        @endif

        @if ($itemsBatchLama->isNotEmpty())
            <div class="po-note">
                Catatan: Ada {{ $itemsBatchLama->count() }} barang lain pada PO ini yang sudah tercetak pada dokumen
                sebelumnya ({{ $itemsBatchLama->pluck('nama_barang')->implode(', ') }}), sehingga tidak ditampilkan lagi
                di cetakan (barang menyusul) ini.
            </div>
        @endif

        <table class="po-totals">
            <tr>
                <td class="label">Subtotal</td>
                <td class="value">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
            </tr>
            <tr class="total-row">
                <td class="label">Total Amount</td>
                <td class="value">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
            </tr>
        </table>

        @if ($purchaseOrder->catatan)
            <div class="po-note">Catatan: {{ $purchaseOrder->catatan }}</div>
        @endif

        <div class="po-signature">
            <div class="po-sign-block">
                Purchased by:
                <div class="po-sign-line"></div>
                <p style="margin:0;">{{ $purchaseOrder->pembuat->name }}</p>
                <p class="po-sign-role">Logistic and Purchase</p>
                <div class="po-footnote">Dicetak otomatis dari Sistem Procurement Kapal PT. Tri Sakti Lautan Mas pada
                    {{ now()->format('d M Y H:i') }}.</div>

            </div>


        </div>
    @endsection
