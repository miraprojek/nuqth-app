/*
 * Formulir SPMB bertahap (progressive enhancement): tanpa JS semua langkah tampil sebagai satu formulir panjang.
 * Dengan JS: satu fieldset per layar, validasi bawaan browser per langkah sebelum lanjut, jalur memfilter
 * berkas wajib & gelombang memfilter jalur, langkah terakhir menampilkan ringkasan. Bila server mengembalikan
 * galat, langkah pertama yang memuat [aria-invalid] dibuka.
 */
export function pasangLangkah(form) {
    const langkah = [...form.querySelectorAll('[data-nq-langkah]')];
    const penanda = [...form.querySelectorAll('[data-nq-penanda-item]')];
    const kembali = form.querySelector('[data-nq-langkah-kembali]');
    const lanjut = form.querySelector('[data-nq-langkah-lanjut]');
    const kirim = form.querySelector('[data-nq-langkah-kirim]');
    const ringkas = form.querySelector('[data-nq-ringkas]');
    const gelombang = form.querySelector('[data-nq-pilih-gelombang]');
    let kini = 0;

    const tampil = (i, fokus = true) => {
        kini = Math.max(0, Math.min(i, langkah.length - 1));
        langkah.forEach((l, n) => l.classList.toggle('is-aktif', n === kini));
        penanda.forEach((p, n) => {
            p.classList.toggle('is-lewat', n < kini);
            p.classList.toggle('is-kini', n === kini);
            if (n === kini) p.setAttribute('aria-current', 'step'); else p.removeAttribute('aria-current');
        });
        kembali.hidden = kini === 0;
        lanjut.hidden = kini === langkah.length - 1;
        kirim.hidden = kini !== langkah.length - 1;
        if (kini === langkah.length - 1) isiRingkas();
        if (fokus) {
            langkah[kini].querySelector('legend')?.setAttribute('tabindex', '-1');
            langkah[kini].querySelector('legend')?.focus({ preventScroll: true });
            form.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    };

    const sah = (l) => {
        const medan = [...l.querySelectorAll('input, select, textarea')].filter((m) => !m.closest('[hidden]'));
        for (const m of medan) {
            if (!m.checkValidity()) {
                m.reportValidity();
                return false;
            }
        }
        return true;
    };

    const aturJalur = () => {
        const izin = (gelombang?.selectedOptions[0]?.dataset.jalur ?? '').split(',').filter(Boolean);
        form.querySelectorAll('[data-nq-jalur]').forEach((el) => {
            const tampak = izin.length === 0 || izin.includes(el.dataset.nqJalur);
            el.hidden = !tampak;
            const r = el.querySelector('input');
            r.disabled = !tampak;
            if (!tampak) r.checked = false;
        });
        aturBerkas();
    };

    const aturBerkas = () => {
        const pilih = form.querySelector('input[name="spmb_jalur_id"]:checked');
        const wajib = (pilih?.dataset.dokumen ?? '').split(',').filter(Boolean);
        form.querySelectorAll('[data-nq-dokumen]').forEach((el) => {
            const w = wajib.includes(el.dataset.nqDokumen);
            el.querySelector('[data-nq-wajib]').hidden = !w;
            el.querySelector('input[type="file"]').required = w;
        });
    };

    const isiRingkas = () => {
        if (!ringkas) return;
        const nilai = (nama) => {
            const el = form.elements.namedItem(nama);
            if (!el) return '';
            if (el instanceof RadioNodeList) {
                const r = [...el].find((x) => x.checked);
                return r ? r.closest('label')?.querySelector('strong')?.textContent.trim() ?? r.value : '';
            }
            if (el.tagName === 'SELECT') return el.selectedOptions[0]?.textContent.trim() ?? '';
            return el.value.trim();
        };
        const berkas = [...form.querySelectorAll('input[type="file"]')].filter((f) => f.files.length).length;
        const baris = [
            ['Gelombang', nilai('spmb_gelombang_id')], ['Jalur', nilai('spmb_jalur_id')], ['Asrama', nilai('tipe_asrama')],
            ['Nama', nilai('nama')], ['Tanggal lahir', nilai('tanggal_lahir')], ['Wali', nilai('wali_nama')],
            ['WhatsApp', nilai('wali_phone')], ['Berkas dipilih', String(berkas)],
        ];
        ringkas.replaceChildren(...baris.flatMap(([k, v]) => {
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = k;
            dd.textContent = v || '—';
            return [dt, dd];
        }));
    };

    gelombang?.addEventListener('change', aturJalur);
    form.addEventListener('change', (e) => { if (e.target.name === 'spmb_jalur_id') aturBerkas(); });
    lanjut.addEventListener('click', () => { if (sah(langkah[kini])) tampil(kini + 1); });
    kembali.addEventListener('click', () => tampil(kini - 1));
    form.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && kini < langkah.length - 1) {
            e.preventDefault();
            if (sah(langkah[kini])) tampil(kini + 1);
        }
    });
    form.addEventListener('submit', (e) => {
        const salah = langkah.findIndex((l) => !sah(l));
        if (salah !== -1) { e.preventDefault(); tampil(salah); return; }
        kirim.disabled = true;
        kirim.setAttribute('aria-busy', 'true');
    });

    aturJalur();
    const galat = langkah.findIndex((l) => l.querySelector('[aria-invalid="true"]'));
    tampil(galat === -1 ? 0 : galat, false);
}
