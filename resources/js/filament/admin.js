/*
 * Perilaku UI Panel Admin (SPEC §15A.6, §15A.8 — Zona Operasional).
 * Ringan & tanpa dependensi: Alpine dari Livewire, gerak lewat CSS (resources/css/tokens.css).
 * Aman terhadap morphing Livewire: hanya Alpine.data + event dokumen, tidak menyentuh DOM komponen.
 */

import { nqGridNilai } from './nilai';

function daftarkan(Alpine) {
    // Lembar input nilai (Fase 4).
    Alpine.data('nqGridNilai', nqGridNilai);

    // Banner luring: status jaringan perangkat (§15A.6 butir 5).
    Alpine.data('nqJaringan', () => ({
        luring: !navigator.onLine,
        init() {
            this.keOnline = () => { this.luring = false; };
            this.keOffline = () => { this.luring = true; };
            window.addEventListener('online', this.keOnline);
            window.addEventListener('offline', this.keOffline);
        },
        destroy() {
            window.removeEventListener('online', this.keOnline);
            window.removeEventListener('offline', this.keOffline);
        },
    }));

    // Slide-over "Panduan & Contoh" (§15A.6 butir 1).
    Alpine.data('nqPanduan', () => ({
        terbuka: false,
        kembaliKe: null,
        buka() {
            this.kembaliKe = document.activeElement;
            this.terbuka = true;
            this.$nextTick(() => this.$refs.panel?.focus());
        },
        tutup() {
            if (!this.terbuka) {
                return;
            }
            this.terbuka = false;
            this.kembaliKe?.focus?.();
        },
    }));

    // Count-up angka skor (Zona Showcase §15A.8, D-108): teks server sudah berisi angka akhir (aman tanpa JS & saat
    // morphing Livewire); animasi hanya sekali saat elemen dibuat, dilewati bila prefers-reduced-motion.
    Alpine.data('nqHitung', (target) => ({
        init() {
            const akhir = Number(target);
            if (!Number.isFinite(akhir) || akhir <= 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            const el = this.$el;
            const durasi = 700;
            const mulai = performance.now();
            const langkah = (t) => {
                const p = Math.min(1, (t - mulai) / durasi);
                const e = 1 - Math.pow(1 - p, 3);
                el.textContent = Math.round(akhir * e).toLocaleString('id-ID');
                if (p < 1) {
                    requestAnimationFrame(langkah);
                }
            };
            el.textContent = '0';
            requestAnimationFrame(langkah);
        },
    }));

    // Status jaringan bersama untuk tombol yang harus menunggu sinyal (mis. Simpan absen).
    Alpine.store('nqJaringan', {
        luring: !navigator.onLine,
    });
    window.addEventListener('online', () => { Alpine.store('nqJaringan').luring = false; });
    window.addEventListener('offline', () => { Alpine.store('nqJaringan').luring = true; });
}

if (window.Alpine) {
    daftarkan(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => daftarkan(window.Alpine));
}

/*
 * Sidebar: hanya grup yang berisi halaman aktif yang terbuka (§15A.5 A).
 * Dijalankan saat muat & setelah wire:navigate; pengguna tetap bisa membuka grup lain secara manual.
 */
function rapikanGrupSidebar() {
    const store = window.Alpine?.store?.('sidebar');
    const grup = [...document.querySelectorAll('.fi-sidebar-group.fi-collapsible[data-group-label]')];
    const aktif = grup.find((g) => g.classList.contains('fi-active'));

    if (!store || !aktif) {
        return;
    }

    store.collapsedGroups = grup
        .filter((g) => g !== aktif)
        .map((g) => g.dataset.groupLabel);
}

document.addEventListener('livewire:navigated', () => requestAnimationFrame(rapikanGrupSidebar));
document.addEventListener('alpine:initialized', () => requestAnimationFrame(rapikanGrupSidebar));
