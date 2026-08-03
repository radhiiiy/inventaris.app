<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // App hanya memuat CSS Bootstrap (resources/css/layout.css), bukan Tailwind.
        // View pagination bawaan Laravel default-nya "pagination::tailwind", yang kalau
        // dipakai tanpa Tailwind CSS membuat teks "Previous"/"Next" yang seharusnya
        // sr-only jadi kelihatan, dan ikon panah SVG-nya tampil raksasa tanpa styling
        // (bug ini muncul di SEMUA halaman yang pakai ->links(): stocks, PR, PO,
        // laporan, vendor, retur). Bootstrap 5 view sudah include di framework,
        // tidak perlu publish apa pun.
    if (app()->environment('production')) {
        URL::forceScheme('https');
    }
        Paginator::useBootstrapFive();
    }
}
