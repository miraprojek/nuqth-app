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
                // Layar Ruang Tunggu ujian lisan (Tahap 12C-2)
                'resources/js/layar-lisan.js',
                // Portal Publik sinematik (Fase 10, D-117)
                'resources/css/publik.css',
                'resources/js/publik.js',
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
