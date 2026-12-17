/*
 * Portal (Fase 12, D-130/D-131): lembar bawah "Bantuan" (Tanya Pemandu · Mulai Tur · Tiket) dan AI Tutor.
 * Vanilla & dimuat dinamis oleh app.js hanya bila elemennya ada. Dialog: Esc menutup, Tab berputar di dalam panel,
 * fokus kembali ke tombol pembuka; gerak hormati prefers-reduced-motion (CSS).
 */

import { pasangPemandu } from './pemandu.js';
import { mesinTur } from './tur/mesin.js';

function fokusDalam(panel) {
    return [...panel.querySelectorAll('a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex="-1"])')]
        .filter((el) => !el.closest('[hidden]') && el.offsetParent !== null);
}

function pasangLembar() {
    const lembar = document.querySelector('[data-nq-bantuan]');
    if (!lembar) {
        return;
    }
    const panel = lembar.querySelector('[data-nq-lembar-panel]');
    let pemicu = null;

    const pilihTab = (nama, fokus = false) => {
        lembar.querySelectorAll('[data-nq-lembar-tab]').forEach((t) => {
            const aktif = t.dataset.nqLembarTab === nama;
            t.setAttribute('aria-selected', aktif ? 'true' : 'false');
            t.tabIndex = aktif ? 0 : -1;
            if (aktif && fokus) {
                t.focus();
            }
        });
        lembar.querySelectorAll('[data-nq-lembar-isi]').forEach((p) => {
            p.hidden = p.dataset.nqLembarIsi !== nama;
        });
    };

    const buka = (tab = 'pemandu') => {
        pemicu = document.activeElement;
        lembar.hidden = false;
        document.body.style.overflow = 'hidden';
        pilihTab(tab);
        requestAnimationFrame(() => (lembar.querySelector('[data-nq-lembar-isi]:not([hidden]) textarea') || panel).focus());
    };
    const tutup = () => {
        if (lembar.hidden) {
            return;
        }
        lembar.hidden = true;
        document.body.style.overflow = '';
        pemicu?.focus?.();
    };

    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-nq-bantuan-buka]')) {
            buka();
        } else if (e.target.closest('[data-nq-lembar-tutup]')) {
            tutup();
        } else if (e.target.closest('[data-nq-lembar-tab]')) {
            pilihTab(e.target.closest('[data-nq-lembar-tab]').dataset.nqLembarTab);
        }
    });
    document.addEventListener('nq-tutup-lembar', () => {
        lembar.hidden = true;
        document.body.style.overflow = '';
    });
    lembar.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            tutup();
        } else if ((e.key === 'ArrowRight' || e.key === 'ArrowLeft') && e.target.closest('[data-nq-lembar-tab]')) {
            const tab = [...lembar.querySelectorAll('[data-nq-lembar-tab]')];
            const i = tab.indexOf(e.target.closest('[data-nq-lembar-tab]'));
            const n = (i + (e.key === 'ArrowRight' ? 1 : -1) + tab.length) % tab.length;
            pilihTab(tab[n].dataset.nqLembarTab, true);
        } else if (e.key === 'Tab') {
            const f = fokusDalam(panel);
            if (!f.length) {
                return;
            }
            if (e.shiftKey && document.activeElement === f[0]) {
                e.preventDefault();
                f[f.length - 1].focus();
            } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
                e.preventDefault();
                f[0].focus();
            }
        }
    });
}

export function pasangPortalAi() {
    pasangPemandu();
    pasangLembar();
    if (document.getElementById('nq-tur-data')) {
        mesinTur();
    }
    if (document.querySelector('[data-nq-tutor]')) {
        import('./tutor.js').then(({ pasangTutor }) => pasangTutor()).catch(() => {});
    }
}
