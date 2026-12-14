import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    // Isi VITE_HMR_HOST di .env dengan IP laptop/PC kalau ingin membuka aplikasi dari perangkat lain
    // di jaringan yang sama (mis. VITE_HMR_HOST=192.168.1.5). Kosongkan kalau hanya dipakai di localhost.
    const hmrHost = env.VITE_HMR_HOST;

    return {
        plugins: [
            laravel({
                input: [
                    'resources/css/app.css',
                    'resources/js/app.js',
                    'resources/css/layout.css',
                    'resources/js/layout.js',
                ],
                refresh: true,
            }),
            tailwindcss(),
        ],
        server: {
            host: '0.0.0.0', // supaya vite bisa diakses dari perangkat lain, bukan cuma localhost
            cors: true, // izinkan request cross-origin dari Laravel (port 8000) ke Vite (port 5173)
            hmr: hmrHost ? { host: hmrHost } : undefined,
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
