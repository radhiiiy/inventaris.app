@extends('layouts.print')
@section('title', 'Cetak Surat Jalan ' . $goodsDelivery->kode)

@php
    $backUrl = $goodsDelivery->purchase_request_id
        ? route('purchase-requests.show', $goodsDelivery->purchase_request_id)
        : route('purchase-orders.index');
@endphp

@section('content')
    <style>
        @page {
            size: A4;
            margin: 15mm;
        }

        * {
            box-sizing: border-box;
        }

        .sppb-wrap {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 13px;
            color: #111;
        }

        /* HEADER */
        .sppb-wrap .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 6px;
        }

        .sppb-wrap .company {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .sppb-wrap .logo {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: #16386b;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 10px;
            text-align: center;
            border: 3px double #d4af37;
        }

        .sppb-wrap .company-name {
            font-weight: bold;
            font-size: 16px;
            letter-spacing: 0.3px;
        }

        .sppb-wrap .company-tag {
            font-size: 10px;
            font-style: italic;
            letter-spacing: 0.5px;
        }

        .sppb-wrap .sppb-no {
            border: 1px solid #000;
            padding: 6px 10px;
            font-size: 13px;
            white-space: nowrap;
        }

        .sppb-wrap .sppb-no .dotted {
            display: inline-block;
            border-bottom: 1px dotted #000;
            min-width: 140px;
            font-weight: bold;
            text-align: center;
        }

        .sppb-wrap .kantor-pusat {
            display: inline-block;
            border: 1px solid #000;
            padding: 4px 10px;
            font-weight: bold;
            margin: 8px 0 2px 0;
        }

        .sppb-wrap .title-block {
            text-align: center;
            margin: 4px 0 14px 0;
        }

        .sppb-wrap .title-block .sub {
            font-weight: bold;
            letter-spacing: 1px;
        }

        .sppb-wrap .title-block h1 {
            font-size: 18px;
            text-decoration: underline;
            margin: 4px 0 0 0;
            letter-spacing: 0.5px;
        }

        /* INFO ROWS */
        .sppb-wrap .info-rows {
            margin: 12px 0 8px 0;
            font-size: 13px;
        }

        .sppb-wrap .info-rows .row {
            display: flex;
            margin-bottom: 3px;
        }

        .sppb-wrap .info-rows .label {
            width: 230px;
            flex-shrink: 0;
        }

        .sppb-wrap .info-rows .value {
            flex: 1;
            border-bottom: 1px dotted #000;
            padding-left: 6px;
            font-style: italic;
            font-weight: bold;
        }

        .sppb-wrap .kondisi-legend {
            display: flex;
            margin: 10px 230px 0;
            font-size: 12px;
        }

        .sppb-wrap .kondisi-legend div {
            padding: 5px 10px;
            border: 1px solid #000;
        }

        .sppb-wrap .kondisi-legend .k-label {
            font-weight: bold;
        }

        /* MAIN TABLE */
        .sppb-wrap table.main {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        .sppb-wrap table.main th,
        .sppb-wrap table.main td {
            border: 1px solid #000;
            padding: 6px 8px;
            vertical-align: middle;
        }

        .sppb-wrap table.main th {
            background: #f2f2f2;
            font-size: 12px;
            text-align: center;
        }

        .sppb-wrap table.main td {
            font-size: 13px;
        }

        .sppb-wrap .col-no {
            width: 34px;
            text-align: center;
        }

        .sppb-wrap .col-jumlah {
            width: 60px;
            text-align: center;
        }

        .sppb-wrap .col-satuan {
            width: 60px;
            text-align: center;
        }

        .sppb-wrap .col-tgl {
            width: 100px;
        }

        .sppb-wrap .col-peruntukan {
            width: 130px;
        }

        .sppb-wrap .col-kondisi {
            width: 60px;
            text-align: center;
        }

        .sppb-wrap .part-number {
            display: block;
            font-size: 10px;
            font-style: italic;
            color: #555;
            margin-top: 2px;
        }

        /* FOOTER SIGNATURE TABLE */
        .sppb-wrap table.footer {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0;
        }

        .sppb-wrap table.footer th {
            border-top: none !important;
            border: 1px solid #000000;
            background: #f2f2f2;
            font-size: 12px;
            padding: 5px;
            text-align: center;
        }

        .sppb-wrap table.footer td {
            border: 1px solid #000;
            padding: 6px 8px;
            font-size: 12px;
            vertical-align: top;
        }

        .sppb-wrap .sign-space {
            height: 55px;
        }

        .sppb-wrap .sign-name-row {
            font-size: 11px;
            line-height: 1.5;
        }

        .sppb-wrap .keterangan-cell {
            font-size: 11px;
            line-height: 1.6;
        }

        .sppb-wrap .footer-note {
            text-align: center;
            font-size: 10px;
            color: #666;
            margin-top: 25px;
        }
    </style>

    <div class="sppb-wrap">

        <div class="header">
            <div class="company">

                <div>
                    <div class="company-name">PT. TRI SAKTI LAUTAN MAS</div>
                    <div class="company-tag">A RO-RO FERRY COMPANY</div>
                </div>
            </div>
            <div class="sppb-no">No. SPPB : <span class="dotted">{{ $goodsDelivery->kode }}</span></div>
        </div>

        <div class="kantor-pusat">KANTOR PUSAT</div>

        <div class="title-block">
            <div class="sub">DARAT KE DARAT</div>
            <h1>SURAT PENGANTAR PENGIRIMAN BARANG ( SPPB )</h1>
        </div>

        <div class="info-rows">
            <div class="row">
                <div class="label">HARI / TANGGAL PENGIRIMAN</div>
                <div class="value">{{ \Carbon\Carbon::parse($goodsDelivery->tanggal_kirim)->translatedFormat('l, d F Y') }}
                </div>
            </div>
            <div class="row">
                <div class="label">TUJUAN PENGIRIMAN</div>
                <div class="value">{{ $goodsDelivery->purchaseRequest->kapal ?? '-' }}</div>
            </div>
            <div class="row">
                <div class="label">REFERENSI</div>
                <div class="value">
                    {{ $goodsDelivery->purchaseRequest->kode ?? '-' }}
                    @if ($goodsDelivery->purchaseOrder)
                        &bull; {{ $goodsDelivery->purchaseOrder->kode }}
                    @endif
                </div>
            </div>
        </div>

        <div class="kondisi-legend">
            <div class="k-label">Kondisi</div>
            <div>A = Baru</div>
            <div>B = Bekas Bisa Pakai</div>
            <div>C = Selesai direpair</div>
        </div>

        <table class="main">
            <thead>
                <tr>
                    <th class="col-no">No.</th>
                    <th>Nama Barang</th>
                    <th class="col-jumlah">Jumlah</th>
                    <th class="col-satuan">Satuan</th>
                    <th class="col-tgl">Tanggal DPKK</th>
                    <th class="col-peruntukan">Peruntukkan Barang</th>
                    <th class="col-kondisi">Kondisi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($goodsDelivery->items as $item)
                    <tr>
                        <td class="col-no">{{ $loop->iteration }}.</td>
                        <td>
                            {{ $item->nama_barang }}
                            @if (!empty($item->part_number))
                                <span class="part-number">PN: {{ $item->part_number }}</span>
                            @endif
                        </td>
                        <td class="col-jumlah">{{ $item->qty }}</td>
                        <td class="col-satuan">{{ $item->satuan }}</td>
                        <td class="col-tgl"></td>
                        <td class="col-peruntukan">{{ $goodsDelivery->purchaseRequest->kapal ?? '-' }}</td>
                        <td class="col-kondisi">-</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="footer" >
            <thead>
                <tr>
                    <th style="width:16%">MENGETAHUI</th>
                    <th style="width:18%">YANG MENGELUARKAN</th>
                    <th style="width:16%">YANG MEMBAWA</th>
                    <th style="width:16%">YANG MENERIMA</th>
                    <th style="width:34%">KETERANGAN</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="sign-space"></td>
                    <td class="sign-space"></td>
                    <td class="sign-space"></td>
                    <td class="sign-space"></td>
                    <td class="keterangan-cell" rowspan="2">

                    </td>
                </tr>
                <tr>
                    <td class="sign-name-row">
                        Nama&nbsp;&nbsp;&nbsp;&nbsp;:<br>
                    </td>
                    <td class="sign-name-row">
                        Nama&nbsp;&nbsp;&nbsp;&nbsp;: {{ $goodsDelivery->pengirim->name }}<br>
                    </td>
                    <td class="sign-name-row">
                        Nama&nbsp;&nbsp;&nbsp;&nbsp;:<br>

                    </td>
                    <td class="sign-name-row">
                        Nama&nbsp;&nbsp;&nbsp;&nbsp;: {{ $goodsDelivery->purchaseRequest->kapal ?? '-' }}<br>
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="footer-note">
            Dicetak otomatis dari Sistem Procurement Kapal pada {{ now()->format('d M Y H:i') }}.
        </div>

    </div>
@endsection
