import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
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
        hmr: {
            host: '192.168.18.97', // contoh: '192.168.1.5'
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
