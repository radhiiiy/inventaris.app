<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Sistem Procurement Kapal')</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/layout.css', 'resources/js/layout.js'])
</head>

<body>
    @auth
        <aside class="sidebar" id="appSidebar">
            <div class="sidebar-brand">
                <span><img src="{{ asset('images/logo.png') }}" alt="Logo"></span>
                <div class="brand-name">PT. TRI SAKTI<br>LAUTAN MAS</div>
            </div>

            <nav class="sidebar-nav">
                <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <i class="bi bi-grid-1x2-fill"></i> Dashboard
                </a>
                <div class="sidebar-section">Purchase</div>
                <a href="{{ route('purchase-requests.index') }}"
                    class="nav-link {{ request()->routeIs('purchase-requests.*') ? 'active' : '' }}">
                    <i class="bi bi-diagram-3"></i> Purchase Request
                </a>



                @if (auth()->user()->canExecuteWarehouseFlow())
                    <a href="{{ route('purchase-orders.index') }}"
                        class="nav-link {{ request()->routeIs('purchase-orders.*') ? 'active' : '' }}">
                        <i class="bi bi-box-arrow-up-right"></i> Purchase Order
                    </a>
                    <div class="sidebar-section">Gudang</div>
                    <a href="{{ route('stocks.index') }}"
                        class="nav-link {{ request()->routeIs('stocks.*') ? 'active' : '' }}">
                        <i class="bi bi-box-arrow-in-down"></i> Gudang
                    </a>
                    <a href="{{ route('vendors.index') }}"
                        class="nav-link {{ request()->routeIs('vendors.*') ? 'active' : '' }}">
                        <i class="bi bi-truck"></i> Vendor
                    </a>
                    <a href="{{ route('laporan.index') }}"
                        class="nav-link {{ request()->routeIs('laporan.*') ? 'active' : '' }}">
                        <i class="bi bi-file-earmark-bar-graph"></i> Laporan
                    </a>
                @endif
                @if (auth()->user()->canReportReturn() || auth()->user()->canProcessReturn())
                    <a href="{{ route('returns.index') }}"
                        class="nav-link {{ request()->routeIs('returns.*') ? 'active' : '' }}">
                        <i class="bi bi-box-arrow-in-left"></i> Retur Barang
                    </a>
                @endif
            </nav>

            <div class="sidebar-user">
                <div class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>
                <div class="flex-fill">
                    <div class="name">{{ auth()->user()->name }}</div>
                    <div class="role">{{ auth()->user()->role }}</div>
                </div>
            </div>

            <div class="sidebar-logout">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"><i class="bi bi-box-arrow-right"></i>Log Out</button>
                </form>
            </div>
        </aside>
        <div class="sidebar-overlay" id="sidebarOverlay"></div>
    @endauth

    <div class="main-wrap">
        @auth
            <div class="topbar d-lg-none">
                <button class="btn btn-outline-secondary btn-sm" id="sidebarToggleBtn">
                    <i class="bi bi-list"></i>
                </button>
                <span class="fw-semibold"><i class="bi bi-box-seam-fill"></i> Inventori</span>
                <span style="width:32px;"></span>
            </div>
        @endauth

        <div class="content-area">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </div>
    </div>

    @yield('scripts')
</body>

</html>
