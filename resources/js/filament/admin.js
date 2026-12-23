/*
 * Perilaku UI Panel Admin (SPEC §15A.6, §15A.8 — Zona Operasional).
 * Ringan & tanpa dependensi: Alpine dari Livewire, gerak lewat CSS (resources/css/tokens.css).
 * Aman terhadap morphing Livewire: hanya Alpine.data + event dokumen, tidak menyentuh DOM komponen.
 */

import { nqGridNilai } from './nilai';
import { nqPerekam } from './perekam';
import { mesinTur } from '../tur/mesin.js';
import { pasangPemandu } from '../pemandu.js';

function daftarkan(Alpine) {
    // Lembar input nilai (Fase 4).
    Alpine.data('nqGridNilai', nqGridNilai);

    // Perekam suara setoran (Tahap 12E-3).
    Alpine.store('nqRekam', { sibuk: 0 });
    Alpine.data('nqPerekam', nqPerekam);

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
    // Fase 12 (D-130): bertab Panduan · Tanya Pemandu AI · Tur; dirender di semua halaman.
    Alpine.data('nqPanduan', (tabAwal = 'panduan') => ({
        terbuka: false,
        kembaliKe: null,
        tab: tabAwal,
        buka(tab = null) {
            this.kembaliKe = document.activeElement;
            if (tab) {
                this.tab = tab;
            }
            this.terbuka = true;
            this.$nextTick(() => this.$refs.panel?.focus());
        },
        pilih(tab) {
            this.tab = tab;
            if (tab === 'pemandu') {
                this.$nextTick(() => this.$root.querySelector('[data-nq-pemandu-masukan]')?.focus());
            }
        },
        mulaiTur(kunci) {
            this.terbuka = false;
            mesinTur().mulai(kunci, { pemicu: this.kembaliKe });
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

// Mesin tur (D-129): singleton, menyambung skenario setelah livewire:navigated. Pemandu AI (D-130): delegasi event.
mesinTur();
pasangPemandu();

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

    // Grup tanpa label (Ringkasan, Pesan) tidak pernah diciutkan: di rel ia adalah ikon Beranda.
    store.collapsedGroups = grup
        .filter((g) => g !== aktif && g.dataset.groupLabel !== '')
        .map((g) => g.dataset.groupLabel);
}

document.addEventListener('livewire:navigated', () => requestAnimationFrame(rapikanGrupSidebar));
document.addEventListener('alpine:initialized', () => requestAnimationFrame(rapikanGrupSidebar));

/*
 * Zona Showcase (D-112): modul gerak dimuat terpisah (import dinamis) hanya bila halaman memerlukannya,
 * sehingga layar operasional tidak mengunduh Motion/kanvas sama sekali.
 */
function pasangShowcase() {
    if (document.querySelector('canvas[data-nq-latar]')) {
        import('../showcase/latar.js').then((m) => m.pasangLatar()).catch(() => {});
    }
    if (document.querySelector('[data-nq-tampak], [data-nq-cincin], [data-nq-grafik]')) {
        import('../showcase/muncul.js').then((m) => m.pasangMuncul()).catch(() => {});
    }
}

document.addEventListener('livewire:navigated', () => requestAnimationFrame(pasangShowcase));
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', pasangShowcase);
} else {
    pasangShowcase();
}

// Konten Livewire yang dirender ulang (mis. tombol Perbarui Rapor Pondok) dapat membawa penanda baru.
document.addEventListener('livewire:init', () => {
    window.Livewire?.hook?.('morphed', () => requestAnimationFrame(pasangShowcase));
});

/*
 * Shell Light Fintech (UI v2, D-113).
 * 1) ≥ 1024 px sidebar SELALU ringkas (rel ikon + flyout). CSS sudah mengunci lebar & menyembunyikan label (anti-kedip);
 *    di sini status Alpine ikut ditutup agar localStorage "terbuka" tidak membuat konten bergeser. < 1024 px: laci tak diubah.
 * 2) Tab pil grup topbar disinkronkan dengan grup aktif sidebar setelah wire:navigate.
 * 3) Aksi tombol kapsul navigasi bawah: Cari (fokus pencarian global) & Notifikasi (modal notifikasi database Filament).
 */
const LEBAR_DESKTOP = window.matchMedia('(min-width: 1024px)');

function ringkaskanSidebar() {
    const store = window.Alpine?.store?.('sidebar');
    if (LEBAR_DESKTOP.matches && store?.isOpen) {
        store.close();
    }
}

function selaraskanTabGrup() {
    const tab = document.querySelectorAll('.nq-tab-grup a[data-grup]');
    if (tab.length === 0) {
        return;
    }
    const aktif = document.querySelector('.fi-sidebar-group.fi-active[data-group-label]');
    const label = aktif?.dataset.groupLabel ?? '';
    tab.forEach((a) => {
        const cocok = label !== '' ? a.getAttribute('title') === label : a.dataset.grup === 'Ringkasan' && location.pathname.replace(/\/$/, '') === new URL(a.href).pathname.replace(/\/$/, '');
        a.classList.toggle('nq-aktif', cocok);
        if (cocok) {
            a.setAttribute('aria-current', 'page');
            // Strip tab bisa digulir di laptop sempit (6 grup): pastikan pil aktif terlihat tanpa menggeser halaman.
            const strip = a.parentElement;
            if (strip && strip.scrollWidth > strip.clientWidth) {
                strip.scrollLeft = Math.max(0, a.offsetLeft - (strip.clientWidth - a.offsetWidth) / 2);
            }
        } else {
            a.removeAttribute('aria-current');
        }
    });
}

function shell() {
    ringkaskanSidebar();
    selaraskanTabGrup();
}

document.addEventListener('alpine:initialized', () => requestAnimationFrame(shell));
document.addEventListener('livewire:navigated', () => requestAnimationFrame(shell));
LEBAR_DESKTOP.addEventListener('change', ringkaskanSidebar);

window.nqBukaCari = () => {
    const input = document.querySelector('.fi-topbar .fi-global-search-field input, .fi-global-search-field input');
    if (!input) {
        return;
    }
    window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    input.focus({ preventScroll: true });
};

window.nqBukaNotifikasi = () => {
    window.dispatchEvent(new CustomEvent('open-modal', { detail: { id: 'database-notifications' } }));
};

// Sidik jari / wajah (Tahap 12A, D-133): modul WebAuthn dimuat hanya saat tombol dipakai.
window.nqPasskey = (aksi, opsi) => import('../auth/passkey.js').then((m) => m[aksi](opsi));
