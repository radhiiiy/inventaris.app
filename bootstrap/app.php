<?php

use App\Exceptions\StokTidakCukupException;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Stok tidak cukup: tampilkan sebagai pesan error biasa (bukan halaman 500).
        // Transaksi DB yang sedang berjalan sudah otomatis di-rollback saat exception ini dilempar.
        $exceptions->render(function (StokTidakCukupException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });

        // Sesi / token form kedaluwarsa (lama dibiarkan terbuka): jangan tampilkan "419 Page Expired" mentah.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return redirect()->back()->withInput($request->except(['password', '_token']))
                ->with('error', 'Sesi Anda sudah kedaluwarsa. Silakan ulangi aksi tadi (login kembali kalau diminta).');
        });
    })->create();
