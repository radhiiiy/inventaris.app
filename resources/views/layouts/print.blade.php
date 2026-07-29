<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Cetak Dokumen')</title>
    <style>
        :root {
            --ink: #16213a;
            --muted: #5b6472;
            --border: #16213a;
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: #e9ecf2;
            color: var(--ink);
            font-family: "Segoe UI", Arial, sans-serif;
            margin: 0;
            padding: 24px 0 60px;
        }

        .toolbar {
            max-width: 850px;
            margin: 0 auto 16px;
            padding: 0 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .toolbar .btn {
            border: none;
            border-radius: .5rem;
            padding: .55rem 1.1rem;
            font-weight: 600;
            font-size: .9rem;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: .4rem;
        }

        .btn-print {
            background: #2f5fef;
            color: #fff;
        }

        .btn-back {
            background: #fff;
            color: #16213a;
            border: 1px solid #d5dae3 !important;
        }

        .sheet {
            max-width: 850px;
            margin: 0 auto;
            background: #fff;
            padding: 28px 34px;
            border: 2px solid var(--border);
            box-shadow: 0 4px 18px rgba(16, 24, 40, .12);
        }

        .doc-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            border-bottom: 2px solid var(--border);
            padding-bottom: 12px;
            margin-bottom: 14px;
        }

        .doc-header .company {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .doc-header .logo {
            width: 54px;
            height: 54px;
            border-radius: 10px;
            background: linear-gradient(135deg, #2f5fef, #6a8bff);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            font-weight: 700;
            flex-shrink: 0;
        }

        .doc-header .company-name {
            font-weight: 800;
            font-size: 1.05rem;
            line-height: 1.25;
        }

        .doc-header .company-addr {
            font-size: .74rem;
            color: var(--muted);
            line-height: 1.4;
            margin-top: 2px;
        }

        .doc-header .doc-code-box {
            border: 1px solid var(--border);
            font-size: .74rem;
            min-width: 160px;
        }

        .doc-header .doc-code-box table {
            border-collapse: collapse;
            width: 100%;
        }

        .doc-header .doc-code-box td {
            border: 1px solid var(--border);
            padding: 3px 6px;
        }

        .doc-title {
            text-align: center;
            font-weight: 800;
            font-size: 1.35rem;
            letter-spacing: .02em;
            margin: 10px 0 16px;
            text-transform: uppercase;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            font-size: .86rem;
            margin-bottom: 14px;
        }

        .info-table td {
            padding: 3px 4px;
            vertical-align: top;
        }

        .info-table td.label {
            width: 150px;
            color: var(--muted);
        }

        .info-table td.sep {
            width: 14px;
        }

        table.items {
            width: 100%;
            border-collapse: collapse;
            font-size: .82rem;
            margin-bottom: 16px;
        }

        table.items th,
        table.items td {
            border: 1px solid var(--border);
            padding: 6px 8px;
            text-align: left;
            vertical-align: top;
        }

        table.items th {
            background: #f1f3f8;
            font-weight: 700;
            text-transform: uppercase;
            font-size: .68rem;
            letter-spacing: .03em;
        }

        table.items td.num,
        table.items th.num {
            text-align: center;
        }

        table.totals {
            width: 320px;
            margin-left: auto;
            border-collapse: collapse;
            font-size: .84rem;
            margin-bottom: 16px;
        }

        table.totals td {
            border: 1px solid var(--border);
            padding: 5px 8px;
        }

        table.totals td.label {
            color: var(--muted);
        }

        table.totals tr.grand td {
            font-weight: 800;
            font-size: .92rem;
        }

        .note {
            font-size: .78rem;
            color: var(--muted);
            font-style: italic;
            margin: -6px 0 16px;
        }

        .sign-grid {
            display: grid;
            grid-template-columns: repeat(var(--cols, 4), 1fr);
            gap: 10px;
            margin-top: 26px;
        }

        .sign-box {
            text-align: center;
            font-size: .82rem;
        }

        .sign-box .role {
            font-weight: 600;
            margin-bottom: 46px;
        }

        .sign-box .name {
            border-top: 1px solid var(--border);
            padding-top: 4px;
            font-weight: 700;
        }

        .sign-box .sub {
            color: var(--muted);
            font-size: .74rem;
        }

        .footnote {
            font-size: .68rem;
            color: var(--muted);
            margin-top: 18px;
        }

        @media print {
            body {
                background: #fff;
                padding: 0;
            }

            .toolbar {
                display: none;
            }

            .sheet {
                box-shadow: none;
                border: none;
                max-width: 100%;
                margin: 0;
                padding: 8px 12px;
            }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <a href="{{ $backUrl ?? url()->previous() }}" class="btn btn-back">&larr; Kembali</a>
        <button type="button" class="btn btn-print" onclick="window.print()"><span>&#128424;</span> Cetak / Simpan
            PDF</button>
    </div>

    <div class="sheet">
        @yield('content')
    </div>

    <script>
        window.addEventListener('load', function() {
            setTimeout(function() {
                window.print();
            }, 300);
        });
    </script>
</body>

</html>
