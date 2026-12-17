/*
 * Pemandu AI (Fase 12, D-130) — vanilla, dipakai panel admin & portal. Delegasi event di dokumen sehingga aman terhadap
 * morphing Livewire dan wire:navigate (tidak ada state yang hilang di DOM komponen).
 *
 * Markup: <form data-nq-pemandu-form data-url="…" data-konteks="…"> berisi <textarea name="pertanyaan">, dan
 * <ol data-nq-pemandu-log> untuk percakapan. Tombol jawaban dibuat dari data server (URL buatan server, bukan model).
 */

import { mesinTur } from './tur/mesin.js';

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function el(tag, kelas, teks) {
    const n = document.createElement(tag);
    if (kelas) {
        n.className = kelas;
    }
    if (teks !== undefined) {
        n.textContent = teks;
    }

    return n;
}

/** Teks jawaban → node aman: paragraf per baris kosong, **tebal** saja; semuanya textContent (tanpa innerHTML). */
function teksAman(teks) {
    const wadah = el('div', 'nq-pemandu-teks');
    String(teks || '').split(/\n{2,}/).forEach((paragraf) => {
        const p = el('p');
        paragraf.split(/(\*\*[^*]+\*\*)/g).forEach((bagian) => {
            if (/^\*\*[^*]+\*\*$/.test(bagian)) {
                p.appendChild(el('strong', '', bagian.slice(2, -2)));
            } else if (bagian) {
                p.appendChild(document.createTextNode(bagian));
            }
        });
        wadah.appendChild(p);
    });

    return wadah;
}

function pindah(url) {
    document.dispatchEvent(new CustomEvent('nq-tutup-lembar'));
    window.dispatchEvent(new CustomEvent('nq-tutup-panduan'));
    if (window.Livewire?.navigate) {
        window.Livewire.navigate(url);
    } else {
        window.location.assign(url);
    }
}

function pesan(log, peran, isi) {
    const li = el('li', `nq-pemandu-pesan nq-pemandu-${peran}`);
    if (typeof isi === 'string') {
        li.appendChild(teksAman(isi));
    } else {
        li.appendChild(isi);
    }
    log.appendChild(li);
    li.scrollIntoView({ block: 'end', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });

    return li;
}

function jawaban(data) {
    const frag = el('div');
    frag.appendChild(teksAman(data.teks || ''));
    if (data.sumber === 'lokal') {
        frag.appendChild(el('p', 'nq-pemandu-sumber', 'Jawaban lokal (AI sedang tidak tersedia).'));
    }
    const tombol = Array.isArray(data.tombol) ? data.tombol : [];
    if (tombol.length) {
        const baris = el('div', 'nq-pemandu-tombol');
        tombol.forEach((t) => {
            const b = el('button', t.jenis === 'tur' ? 'nq-pemandu-aksi nq-pemandu-aksi-tur' : 'nq-pemandu-aksi', t.label);
            b.type = 'button';
            b.dataset.jenis = t.jenis;
            b.dataset.url = t.url;
            b.dataset.judul = t.judul;
            baris.appendChild(b);
        });
        frag.appendChild(baris);
    }

    return frag;
}

async function kirim(form) {
    const masukan = form.querySelector('[name="pertanyaan"]');
    const log = form.closest('[data-nq-pemandu]')?.querySelector('[data-nq-pemandu-log]');
    const tanya = (masukan?.value || '').trim();
    if (!log || tanya.length < 3 || form.dataset.sibuk === '1') {
        return;
    }
    form.dataset.sibuk = '1';
    form.querySelector('button[type="submit"]')?.setAttribute('disabled', '');
    pesan(log, 'saya', tanya);
    masukan.value = '';
    const tunggu = pesan(log, 'ai', 'Sedang mencari…');
    tunggu.setAttribute('aria-busy', 'true');

    try {
        const r = await fetch(form.dataset.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify({ pertanyaan: tanya, konteks: form.dataset.konteks || '' }),
        });
        const data = await r.json().catch(() => ({}));
        tunggu.remove();
        if (r.status === 429) {
            pesan(log, 'ai', 'Terlalu banyak pertanyaan dalam satu menit. Tunggu sebentar lalu coba lagi.');
        } else if (!r.ok || !data.ok) {
            pesan(log, 'ai', data.pesan || 'Maaf, Pemandu sedang tidak dapat menjawab. Coba tab Panduan atau Tur Interaktif.');
        } else {
            pesan(log, 'ai', jawaban(data));
        }
    } catch {
        tunggu.remove();
        pesan(log, 'ai', 'Koneksi terputus. Periksa jaringan lalu coba lagi.');
    } finally {
        form.dataset.sibuk = '';
        form.querySelector('button[type="submit"]')?.removeAttribute('disabled');
        masukan?.focus();
    }
}

export function pasangPemandu() {
    if (window.__nqPemandu) {
        return;
    }
    window.__nqPemandu = true;

    document.addEventListener('submit', (e) => {
        const form = e.target.closest?.('[data-nq-pemandu-form]');
        if (form) {
            e.preventDefault();
            kirim(form);
        }
    });
    document.addEventListener('keydown', (e) => {
        const ta = e.target.closest?.('[data-nq-pemandu-form] textarea');
        if (ta && e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            ta.form?.requestSubmit();
        }
    });
    document.addEventListener('click', (e) => {
        const saran = e.target.closest?.('[data-nq-pemandu-saran]');
        if (saran) {
            const form = saran.closest('[data-nq-pemandu]')?.querySelector('[data-nq-pemandu-form]');
            const ta = form?.querySelector('textarea');
            if (form && ta) {
                ta.value = saran.textContent.trim();
                form.requestSubmit();
            }
            return;
        }
        const b = e.target.closest?.('.nq-pemandu-aksi');
        if (!b) {
            return;
        }
        if (b.dataset.jenis === 'tur') {
            document.dispatchEvent(new CustomEvent('nq-tutup-lembar'));
            window.dispatchEvent(new CustomEvent('nq-tutup-panduan'));
            mesinTur().tunjukkan(b.dataset.url, b.dataset.judul || 'halaman ini', { pemicu: b });
        } else {
            pindah(b.dataset.url);
        }
    });
}
