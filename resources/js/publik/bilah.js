/*
 * Bilah SPMB: <select> asli diganti popover listbox (Enter/Spasi/panah/Esc, klik luar). Kirim:
 * Tujuan "status" → /daftar/status, selain itu → /daftar?unit&gelombang&tipe_asrama.
 */
const CHEVRON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';

export function pasangBilah() {
    const form = document.querySelector('[data-nq-bilah]');
    if (!form) return;

    const kolom = [...form.querySelectorAll('[data-nq-bilah-kolom]')];
    let terbuka = null;

    const tutup = (fokusKembali = false) => {
        if (!terbuka) return;
        const { el, pemicu, pop } = terbuka;
        el.classList.remove('is-buka');
        pemicu.setAttribute('aria-expanded', 'false');
        pop.hidden = true;
        if (fokusKembali) pemicu.focus();
        terbuka = null;
    };

    kolom.forEach((el, k) => {
        const pilih = el.querySelector('select');
        if (!pilih) return;
        const idPop = `nq-bilah-pop-${k}`;
        const pemicu = document.createElement('button');
        pemicu.type = 'button';
        pemicu.className = 'nq-bilah-pemicu';
        pemicu.setAttribute('aria-haspopup', 'listbox');
        pemicu.setAttribute('aria-expanded', 'false');
        pemicu.setAttribute('aria-controls', idPop);
        pemicu.setAttribute('aria-labelledby', `${el.querySelector('.nq-bilah-label')?.id ?? ''} ${idPop}-nilai`);
        pemicu.innerHTML = `<span id="${idPop}-nilai"></span>${CHEVRON}`;

        const pop = document.createElement('ul');
        pop.className = 'nq-bilah-pop';
        pop.id = idPop;
        pop.setAttribute('role', 'listbox');
        pop.tabIndex = -1;
        pop.hidden = true;

        const opsi = [...pilih.options].map((o, i) => {
            const li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.id = `${idPop}-${i}`;
            li.dataset.nilai = o.value;
            li.textContent = o.textContent;
            li.addEventListener('click', () => {
                setel(i);
                tutup(true);
            });
            pop.append(li);
            return li;
        });

        let sorot = pilih.selectedIndex;
        const tampilkan = () => {
            pemicu.querySelector('span').textContent = pilih.options[pilih.selectedIndex]?.textContent ?? '';
            opsi.forEach((li, i) => {
                li.setAttribute('aria-selected', String(i === pilih.selectedIndex));
                li.classList.toggle('is-sorot', i === sorot);
            });
            pop.setAttribute('aria-activedescendant', opsi[sorot]?.id ?? '');
        };
        const setel = (i) => {
            pilih.selectedIndex = i;
            sorot = i;
            pilih.dispatchEvent(new Event('change', { bubbles: true }));
            tampilkan();
        };

        pilih.hidden = true;
        pilih.tabIndex = -1;
        pilih.after(pemicu, pop);
        tampilkan();

        const buka = () => {
            tutup();
            sorot = pilih.selectedIndex;
            el.classList.add('is-buka');
            pemicu.setAttribute('aria-expanded', 'true');
            pop.hidden = false;
            tampilkan();
            pop.focus();
            terbuka = { el, pemicu, pop };
        };

        pemicu.addEventListener('click', () => (terbuka?.el === el ? tutup() : buka()));
        pemicu.addEventListener('keydown', (e) => {
            if (['ArrowDown', 'ArrowUp'].includes(e.key)) {
                e.preventDefault();
                buka();
            }
        });
        pop.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                sorot = (sorot + (e.key === 'ArrowDown' ? 1 : -1) + opsi.length) % opsi.length;
                tampilkan();
                opsi[sorot].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                setel(sorot);
                tutup(true);
            } else if (e.key === 'Escape' || e.key === 'Tab') {
                tutup(e.key === 'Escape');
            }
        });
    });

    document.addEventListener('click', (e) => {
        if (terbuka && !terbuka.el.contains(e.target)) tutup();
    });

    form.addEventListener('submit', (e) => {
        const tujuan = form.querySelector('[name="tujuan"]')?.value;
        if (tujuan === 'status') {
            e.preventDefault();
            window.location.href = form.dataset.nqStatus;
        }
    });
}
