/*
 * AI Tutor portal santri (Fase 12, D-131) — vanilla, mobile-first 375 px.
 * Form [data-nq-tutor-form] → POST JSON; jawaban dirender aman (textContent) dengan segmen Arab dibungkus
 * <span|p dir="rtl" lang="ar" class="nq-arab"> (Amiri, line-height 2.0). Pil kuota diperbarui dari respons server.
 */

const ARAB = /([؀-ۿݐ-ݿࢠ-ࣿﭐ-﷿ﹰ-﻿][؀-ۿݐ-ݿࢠ-ࣿﭐ-﷿ﹰ-﻿\sً-ٰٟۖ-ۭ﴾﴿،؛؟]*)/;
const ADA_ARAB = /[؀-ۿﭐ-﷿ﹰ-﻿]/;

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function arab(tag, teks) {
    const n = document.createElement(tag);
    n.className = 'nq-arab';
    n.dir = 'rtl';
    n.lang = 'ar';
    n.textContent = teks.trim();

    return n;
}

/** Teks → fragmen aman: baris Arab penuh jadi paragraf RTL; baris campuran dipecah inline; **tebal** dihormati. */
export function renderTeks(teks) {
    const frag = document.createDocumentFragment();
    String(teks || '').trim().split(/\r?\n/).forEach((baris) => {
        if (!baris.trim()) {
            return;
        }
        const potong = baris.split(ARAB).filter((p) => p !== '');
        const latin = potong.filter((p) => !ADA_ARAB.test(p)).join('').replace(/[\s\p{P}]+/gu, '');
        if (latin === '' && potong.length) {
            frag.appendChild(arab('p', baris));
            return;
        }
        const p = document.createElement('p');
        potong.forEach((bagian) => {
            if (ADA_ARAB.test(bagian) && ARAB.test(bagian)) {
                p.appendChild(arab('span', bagian));
            } else {
                bagian.split(/(\*\*[^*]+\*\*)/g).forEach((b) => {
                    if (/^\*\*[^*]+\*\*$/.test(b)) {
                        const s = document.createElement('strong');
                        s.textContent = b.slice(2, -2);
                        p.appendChild(s);
                    } else if (b) {
                        p.appendChild(document.createTextNode(b));
                    }
                });
            }
        });
        frag.appendChild(p);
    });

    return frag;
}

function gelembung(log, peran, isi, ditandai = false) {
    const li = document.createElement('li');
    li.className = `nq-tutor-pesan nq-tutor-${peran}`;
    if (ditandai) {
        li.classList.add('nq-tutor-ditandai');
    }
    if (typeof isi === 'string') {
        li.appendChild(renderTeks(isi));
    } else {
        li.appendChild(isi);
    }
    log.appendChild(li);
    li.scrollIntoView({ block: 'end', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });

    return li;
}

function perbaruiKuota(akar, kuota) {
    const pil = akar.querySelector('[data-nq-tutor-kuota]');
    if (!pil || !kuota || kuota.sisa === null || kuota.sisa === undefined) {
        return;
    }
    pil.textContent = `Sisa ${kuota.sisa}/${kuota.batas} hari ini`;
    pil.classList.toggle('nq-tutor-kuota-habis', kuota.sisa === 0);
}

async function kirim(akar, form) {
    const log = akar.querySelector('[data-nq-tutor-log]');
    const masukan = form.querySelector('[name="pesan"]');
    const isi = (masukan.value || '').trim();
    if (isi.length < 2 || form.dataset.sibuk === '1') {
        return;
    }
    form.dataset.sibuk = '1';
    const tombol = form.querySelector('button[type="submit"]');
    tombol?.setAttribute('disabled', '');
    akar.querySelector('[data-nq-tutor-kosong]')?.remove();
    // Ambil isi formulir SEBELUM komposer dikosongkan.
    const data = new FormData(form);
    data.set('pesan', isi);
    gelembung(log, 'santri', isi);
    masukan.value = '';
    const tunggu = gelembung(log, 'tutor', 'Tutor sedang berpikir…');
    tunggu.setAttribute('aria-busy', 'true');

    try {
        const r = await fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: data,
        });
        const json = await r.json().catch(() => ({}));
        tunggu.remove();
        if (r.status === 429) {
            gelembung(log, 'tutor', 'Pelan-pelan ya, tunggu sebentar lalu tanya lagi.');
        } else if (!r.ok || !json.ok) {
            gelembung(log, 'tutor', json.pesan || 'Maaf, AI Tutor sedang tidak dapat menjawab.');
        } else {
            gelembung(log, 'tutor', json.jawaban, json.di_luar_koridor);
            form.querySelector('[name="sesi_id"]').value = json.sesi_id;
            perbaruiKuota(akar, json.kuota);
        }
    } catch {
        tunggu.remove();
        gelembung(log, 'tutor', 'Koneksi terputus. Periksa jaringan lalu coba lagi.');
    } finally {
        form.dataset.sibuk = '';
        tombol?.removeAttribute('disabled');
        masukan.focus();
    }
}

export function pasangTutor() {
    const akar = document.querySelector('[data-nq-tutor]');
    if (!akar || akar.dataset.terpasang) {
        return;
    }
    akar.dataset.terpasang = '1';
    const form = akar.querySelector('[data-nq-tutor-form]');

    form?.addEventListener('submit', (e) => {
        e.preventDefault();
        kirim(akar, form);
    });
    form?.querySelector('textarea')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.matchMedia('(min-width: 768px)').matches) {
            e.preventDefault();
            form.requestSubmit();
        }
    });
    // Chip mode = radio; ganti mode/mapel memulai sesi baru.
    akar.querySelectorAll('[name="mode"], [name="mapel_id"]').forEach((el) => el.addEventListener('change', () => {
        form.querySelector('[name="sesi_id"]').value = '';
    }));
}
