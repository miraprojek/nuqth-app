/*
 * Mesin Tur Panduan Interaktif (Fase 12, D-129) — vanilla, tanpa dependensi.
 *
 * - Singleton `window.__nqTur`: SATU overlay + SATU popover yang dipakai ulang. `livewire:navigated` hanya
 *   menyambung skenario lintas halaman (sessionStorage) — overlay tidak pernah ganda.
 * - Sorotan = kotak berlubang (box-shadow raksasa) di atas `[data-nq-tur="kunci"]`. Tiap langkah boleh punya target
 *   desktop (`target`) dan HP (`target_hp`, < 1024 px); target yang tidak ada / tersembunyi dilewati.
 * - Popover: "Langkah X/Y", Kembali, Lanjut, Lewati, Selesai. role="dialog", fokus terjaga (Tab berputar),
 *   Esc menutup (= lewati), ←/→ berpindah, pengumuman aria-live, fokus kembali ke pemicu.
 * - prefers-reduced-motion: perpindahan instan. Durasi lain dari token --nq-dur-*.
 * - Progres (selesai / dilewati) dikirim ke server lewat POST (R1, diri sendiri). Data skenario disisipkan server
 *   sebagai JSON `#nq-tur-data` (sudah difilter per peran & izin).
 */

const KUNCI_SESI = 'nq-tur-aktif';
const LEBAR_DESKTOP = 1024;

function gerakDikurangi() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function desktop() {
    return window.innerWidth >= LEBAR_DESKTOP;
}

function terlihat(el) {
    if (!el) {
        return false;
    }
    const r = el.getBoundingClientRect();
    const gaya = window.getComputedStyle(el);

    return r.width > 0 && r.height > 0 && gaya.visibility !== 'hidden' && gaya.display !== 'none';
}

function punyaTarget(langkah) {
    return Boolean(langkah.target || langkah.target_hp || langkah.pilih);
}

function cariTarget(langkah) {
    const kunci = !desktop() && langkah.target_hp ? langkah.target_hp : langkah.target;
    if (!kunci && !langkah.pilih) {
        return null;
    }
    // `pilih` = selektor CSS (bagian Filament seperti .fi-header-heading); `target` = penanda data-nq-tur milik NUQTH.
    let daftar = [];
    try {
        daftar = kunci ? document.querySelectorAll(`[data-nq-tur="${CSS.escape(kunci)}"]`) : document.querySelectorAll(langkah.pilih);
    } catch {
        daftar = [];
    }
    for (const el of daftar) {
        if (terlihat(el)) {
            return el;
        }
    }

    return null;
}

function bacaData() {
    const el = document.getElementById('nq-tur-data');
    if (!el) {
        return null;
    }
    try {
        return JSON.parse(el.textContent || '{}');
    } catch {
        return null;
    }
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

class MesinTur {
    constructor() {
        this.skenario = null;
        this.langkah = [];
        this.indeks = 0;
        this.pemicu = null;
        this.akar = null;
        this.diikat = false;
        this.aktif = false;
    }

    /** Bangun overlay sekali; dipakai ulang untuk semua skenario & halaman. */
    pasangDom() {
        if (this.akar && document.body.contains(this.akar)) {
            return;
        }
        document.querySelectorAll('[data-nq-tur-akar]').forEach((el) => el.remove());

        const akar = document.createElement('div');
        akar.setAttribute('data-nq-tur-akar', '');
        akar.className = 'nq-tur';
        akar.hidden = true;
        akar.innerHTML = `
            <div class="nq-tur-tirai" data-nq-tur-tirai></div>
            <div class="nq-tur-sorot" data-nq-tur-sorot aria-hidden="true"></div>
            <div class="nq-tur-kartu" role="dialog" aria-modal="true" aria-labelledby="nq-tur-judul" aria-describedby="nq-tur-isi" tabindex="-1" data-nq-tur-kartu>
                <div class="nq-tur-langkah" data-nq-tur-nomor></div>
                <h2 class="nq-tur-judul" id="nq-tur-judul" data-nq-tur-judul></h2>
                <p class="nq-tur-isi" id="nq-tur-isi" data-nq-tur-isi></p>
                <div class="nq-tur-kaki">
                    <button type="button" class="nq-tur-tombol nq-tur-lewati" data-nq-tur-lewati>Lewati</button>
                    <span class="nq-tur-kanan">
                        <button type="button" class="nq-tur-tombol" data-nq-tur-kembali>Kembali</button>
                        <button type="button" class="nq-tur-tombol nq-tur-utama" data-nq-tur-lanjut>Lanjut</button>
                    </span>
                </div>
            </div>
            <div class="sr-only" aria-live="polite" data-nq-tur-umum></div>`;
        document.body.appendChild(akar);
        this.akar = akar;
        this.el = {
            tirai: akar.querySelector('[data-nq-tur-tirai]'),
            sorot: akar.querySelector('[data-nq-tur-sorot]'),
            kartu: akar.querySelector('[data-nq-tur-kartu]'),
            nomor: akar.querySelector('[data-nq-tur-nomor]'),
            judul: akar.querySelector('[data-nq-tur-judul]'),
            isi: akar.querySelector('[data-nq-tur-isi]'),
            lewati: akar.querySelector('[data-nq-tur-lewati]'),
            kembali: akar.querySelector('[data-nq-tur-kembali]'),
            lanjut: akar.querySelector('[data-nq-tur-lanjut]'),
            umum: akar.querySelector('[data-nq-tur-umum]'),
        };
        this.el.lewati.addEventListener('click', () => this.akhiri('dilewati'));
        this.el.kembali.addEventListener('click', () => this.ke(this.indeks - 1, -1));
        this.el.lanjut.addEventListener('click', () => (this.terakhir() ? this.akhiri('selesai') : this.ke(this.indeks + 1, 1)));
        this.el.tirai.addEventListener('click', () => this.el.kartu.focus());
    }

    ikatGlobal() {
        if (this.diikat) {
            return;
        }
        this.diikat = true;
        this.onKey = (e) => this.tombol(e);
        this.onUbah = () => this.aktif && this.tata();
        document.addEventListener('keydown', this.onKey, true);
        window.addEventListener('resize', this.onUbah, { passive: true });
        window.addEventListener('scroll', this.onUbah, { passive: true, capture: true });
    }

    lepasGlobal() {
        if (!this.diikat) {
            return;
        }
        this.diikat = false;
        document.removeEventListener('keydown', this.onKey, true);
        window.removeEventListener('resize', this.onUbah);
        window.removeEventListener('scroll', this.onUbah, true);
    }

    data() {
        return bacaData() || { skenario: {}, progres: '' };
    }

    /** Mulai skenario (kunci dari registri server). Dari langkah tertentu bila melanjutkan lintas halaman. */
    mulai(kunci, opsi = {}) {
        const data = this.data();
        const sk = opsi.skenario || data.skenario?.[kunci];
        if (!sk || !Array.isArray(sk.langkah) || sk.langkah.length === 0) {
            return false;
        }

        // Skenario yang dimulai di halaman lain: pindah dulu, lanjutkan setelah livewire:navigated / muat ulang.
        if (sk.url && !opsi.lanjutan && !this.diHalaman(sk.url)) {
            sessionStorage.setItem(KUNCI_SESI, JSON.stringify({ kunci, indeks: 0, skenario: opsi.skenario || null }));
            this.pindah(sk.url);
            return true;
        }

        this.skenario = { kunci, versi: sk.versi || 1, judul: sk.judul, sementara: Boolean(sk.sementara), data: opsi.skenario || null };
        this.langkah = sk.langkah;
        this.pemicu = opsi.pemicu || document.activeElement;
        this.pasangDom();
        this.ikatGlobal();
        this.aktif = true;
        this.akar.hidden = false;
        document.documentElement.classList.add('nq-tur-hidup');
        this.ke(Math.max(0, Math.min(opsi.indeks || 0, this.langkah.length - 1)), 1);

        return true;
    }

    diHalaman(url) {
        try {
            const tujuan = new URL(url, window.location.origin);
            return tujuan.pathname.replace(/\/$/, '') === window.location.pathname.replace(/\/$/, '');
        } catch {
            return true;
        }
    }

    pindah(url) {
        if (window.Livewire?.navigate) {
            window.Livewire.navigate(url);
        } else {
            window.location.assign(url);
        }
    }

    /** "Tunjukkan di Layar" (Pemandu): tur sementara 3 langkah di halaman fitur; tidak dicatat sebagai progres. */
    tunjukkan(url, judul, opsi = {}) {
        const skenario = {
            judul: `Letak ${judul}`,
            sementara: true,
            url,
            langkah: [
                { pilih: ".fi-header-heading, .nq-p-judul, main h1", judul, isi: `Inilah halaman ${judul}. Daftar dan formulirnya ada di bawah judul ini.` },
                { pilih: ".fi-header .fi-ac, .fi-header-actions-ctn", judul: "Tombol aksi utama", isi: "Tombol untuk membuat atau memproses data halaman ini ada di sini. Pemandu tidak menekannya untuk Anda." },
                { target: "shell-panduan", target_hp: "shell-panduan", judul: "Butuh langkah rinci?", isi: "Buka Panduan & Contoh untuk langkah-langkah dan contoh pengisian halaman ini." },
            ],
        };

        return this.mulai("fitur", { ...opsi, skenario });
    }

    terakhir() {
        for (let i = this.indeks + 1; i < this.langkah.length; i++) {
            if (cariTarget(this.langkah[i]) || !punyaTarget(this.langkah[i])) {
                return false;
            }
        }

        return true;
    }

    /** Pindah ke langkah i; arah ±1 untuk melompati target yang tidak ada. */
    ke(i, arah) {
        let n = i;
        while (n >= 0 && n < this.langkah.length && punyaTarget(this.langkah[n]) && !cariTarget(this.langkah[n])) {
            n += arah || 1;
        }
        if (n < 0) {
            n = this.indeks;
        }
        if (n >= this.langkah.length) {
            this.akhiri('selesai');
            return;
        }

        this.indeks = n;
        const l = this.langkah[n];
        const target = cariTarget(l);
        const total = this.langkah.length;

        this.el.nomor.textContent = `Langkah ${n + 1}/${total}`;
        this.el.judul.textContent = l.judul || '';
        this.el.isi.textContent = l.isi || '';
        this.el.kembali.hidden = n === 0;
        this.el.lanjut.textContent = this.terakhir() ? 'Selesai' : 'Lanjut';
        this.el.umum.textContent = `Langkah ${n + 1} dari ${total}: ${l.judul || ''}`;
        this.target = target;

        if (target) {
            target.scrollIntoView({ block: 'center', inline: 'nearest', behavior: gerakDikurangi() ? 'auto' : 'smooth' });
        }
        this.akar.classList.toggle('nq-tur-tengah', !target);
        this.tata();
        sessionStorage.setItem(KUNCI_SESI, JSON.stringify({ kunci: this.skenario.kunci, indeks: n, skenario: this.skenario.data }));
        requestAnimationFrame(() => this.el.kartu.focus({ preventScroll: true }));
    }

    /** Posisikan sorotan & popover (flip atas/bawah, jaga di dalam layar). */
    tata() {
        if (!this.aktif) {
            return;
        }
        const kartu = this.el.kartu;
        const sorot = this.el.sorot;
        const t = this.target && document.body.contains(this.target) ? this.target : null;

        if (!t) {
            sorot.style.opacity = '0';
            kartu.style.left = '50%';
            kartu.style.top = '50%';
            kartu.style.transform = 'translate(-50%, -50%)';
            return;
        }

        const r = t.getBoundingClientRect();
        const jarak = 6;
        sorot.style.opacity = '1';
        sorot.style.left = `${r.left - jarak}px`;
        sorot.style.top = `${r.top - jarak}px`;
        sorot.style.width = `${r.width + jarak * 2}px`;
        sorot.style.height = `${r.height + jarak * 2}px`;

        const lebar = Math.min(kartu.offsetWidth || 320, window.innerWidth - 24);
        const tinggi = kartu.offsetHeight || 180;
        const bawah = r.bottom + 14;
        const atas = r.top - 14 - tinggi;
        const top = bawah + tinggi <= window.innerHeight - 12 || atas < 12 ? Math.min(bawah, window.innerHeight - tinggi - 12) : atas;
        const left = Math.min(Math.max(12, r.left + r.width / 2 - lebar / 2), window.innerWidth - lebar - 12);

        kartu.style.transform = 'none';
        kartu.style.left = `${left}px`;
        kartu.style.top = `${Math.max(12, top)}px`;
    }

    tombol(e) {
        if (!this.aktif) {
            return;
        }
        if (e.key === 'Escape') {
            e.preventDefault();
            this.akhiri('dilewati');
        } else if (e.key === 'ArrowRight' && !e.altKey) {
            e.preventDefault();
            this.terakhir() ? this.akhiri('selesai') : this.ke(this.indeks + 1, 1);
        } else if (e.key === 'ArrowLeft' && !e.altKey && this.indeks > 0) {
            e.preventDefault();
            this.ke(this.indeks - 1, -1);
        } else if (e.key === 'Tab') {
            // Fokus terjaga di popover.
            const fokus = [...this.el.kartu.querySelectorAll('button:not([hidden])')];
            if (fokus.length === 0) {
                return;
            }
            const pertama = fokus[0];
            const akhir = fokus[fokus.length - 1];
            if (!this.el.kartu.contains(document.activeElement)) {
                e.preventDefault();
                pertama.focus();
            } else if (e.shiftKey && (document.activeElement === pertama || document.activeElement === this.el.kartu)) {
                e.preventDefault();
                akhir.focus();
            } else if (!e.shiftKey && document.activeElement === akhir) {
                e.preventDefault();
                pertama.focus();
            }
        }
    }

    akhiri(status) {
        if (!this.aktif) {
            return;
        }
        const sk = this.skenario;
        const indeks = this.indeks;
        this.aktif = false;
        this.akar.hidden = true;
        document.documentElement.classList.remove('nq-tur-hidup');
        sessionStorage.removeItem(KUNCI_SESI);
        this.lepasGlobal();
        this.catat(sk, status, indeks);
        document.querySelectorAll('.nq-tur-tawaran').forEach((el) => { el.hidden = true; });
        document.dispatchEvent(new CustomEvent('nq-tur-selesai', { detail: { skenario: sk?.kunci, status } }));
        this.pemicu?.focus?.({ preventScroll: true });
        this.pemicu = null;
    }

    catat(sk, status, indeks) {
        const url = this.data().progres;
        if (!sk || !url || sk.sementara || sk.data) {
            return;
        }
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({ skenario: sk.kunci, status, langkah: indeks + 1, versi: sk.versi }),
        }).catch(() => {});
    }

    /** Setelah navigasi (SPA Livewire atau muat ulang): lanjutkan skenario yang sedang berjalan, tanpa overlay ganda. */
    sambung() {
        if (this.aktif) {
            // Halaman berganti saat tur berjalan: bangun ulang target di halaman baru.
            this.pasangDom();
            this.ke(this.indeks, 1);
            return;
        }
        let simpan = null;
        try {
            simpan = JSON.parse(sessionStorage.getItem(KUNCI_SESI) || 'null');
        } catch {
            simpan = null;
        }
        if (simpan?.kunci) {
            this.mulai(simpan.kunci, { indeks: simpan.indeks || 0, lanjutan: true, skenario: simpan.skenario || undefined });
        }
    }
}

export function mesinTur() {
    if (!window.__nqTur) {
        window.__nqTur = new MesinTur();
        const sambung = () => setTimeout(() => window.__nqTur.sambung(), 60);
        document.addEventListener('livewire:navigated', sambung);
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', sambung, { once: true });
        } else {
            sambung();
        }
        // Pemicu deklaratif: <button data-nq-tur-mulai="kunci"> (portal & admin).
        document.addEventListener('click', (e) => {
            const tombol = e.target.closest?.('[data-nq-tur-mulai]');
            if (tombol) {
                e.preventDefault();
                document.dispatchEvent(new CustomEvent('nq-tutup-lembar'));
                window.dispatchEvent(new CustomEvent('nq-tutup-panduan'));
                window.__nqTur.mulai(tombol.getAttribute('data-nq-tur-mulai'), { pemicu: tombol });
            }
        });
        window.addEventListener('nq-tur-mulai', (e) => window.__nqTur.mulai(e.detail?.skenario, { pemicu: document.activeElement }));
    }

    return window.__nqTur;
}
