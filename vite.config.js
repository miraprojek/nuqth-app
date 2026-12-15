import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // Panel admin Filament (SPEC §15A.7)
                'resources/css/filament/admin/theme.css',
                'resources/js/filament/admin.js',
                // Mode Kiosk gerbang (Zona Showcase §15A.8)
                'resources/css/kiosk.css',
                'resources/js/kiosk.js',
                // Layar Bel & kiosk Buku Tamu (Fase 8)
                'resources/js/layanan-kiosk.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
