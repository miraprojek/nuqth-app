/*
 * Kursor kustom: hanya (hover:hover) and (pointer:fine), dipanggil hanya bila tidak reduced-motion.
 * Membesar di [a, button, [data-klik]], cincin berongga saat ditekan, sembunyi di atas isian (kursor bawaan).
 * ?rec di URL = mode rekam (lebih besar & kontras).
 */
export function pasangKursor() {
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

    const el = document.createElement('div');
    el.className = 'nq-kursor';
    el.setAttribute('aria-hidden', 'true');
    if (new URLSearchParams(window.location.search).has('rec')) el.classList.add('nq-kursor--rekam');
    document.body.append(el);
    document.documentElement.classList.add('nq-kursor-aktif');

    let tujuan = { x: -100, y: -100 };
    let kini = { x: -100, y: -100 };
    let jalan = false;

    const gerak = () => {
        kini.x += (tujuan.x - kini.x) * 0.32;
        kini.y += (tujuan.y - kini.y) * 0.32;
        el.style.transform = `translate3d(${kini.x}px, ${kini.y}px, 0)`;
        if (Math.abs(tujuan.x - kini.x) + Math.abs(tujuan.y - kini.y) > 0.2) {
            requestAnimationFrame(gerak);
        } else {
            jalan = false;
        }
    };

    window.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'mouse') return;
        tujuan = { x: e.clientX, y: e.clientY };
        const t = e.target instanceof Element ? e.target : null;
        el.classList.toggle('is-sembunyi', !!t?.closest('input, textarea, select, [contenteditable], .nq-bilah-pop'));
        el.classList.toggle('is-klik', !!t?.closest('a, button, [data-klik], label, [role="option"]'));
        el.classList.toggle('is-gelap', !!t?.closest('[data-nq-gelap]'));
        if (!jalan) {
            jalan = true;
            requestAnimationFrame(gerak);
        }
    }, { passive: true });

    window.addEventListener('pointerdown', () => el.classList.add('is-tekan'));
    window.addEventListener('pointerup', () => el.classList.remove('is-tekan'));
    document.addEventListener('pointerleave', () => el.classList.add('is-sembunyi'));
    document.addEventListener('pointerenter', () => el.classList.remove('is-sembunyi'));
}
