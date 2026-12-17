/* Navbar: .is-padat setelah gulir > 30% tinggi layar (rAF, pasif). Menu HP dengan Esc & klik luar. */
export function pasangNavbar() {
    const nav = document.querySelector('[data-nq-navbar]');
    if (!nav) return;

    let tertunda = false;
    const perbarui = () => {
        tertunda = false;
        nav.classList.toggle('is-padat', window.scrollY > window.innerHeight * 0.3);
    };
    window.addEventListener('scroll', () => {
        if (!tertunda) {
            tertunda = true;
            requestAnimationFrame(perbarui);
        }
    }, { passive: true });
    perbarui();

    const tombol = nav.querySelector('[data-nq-menu]');
    const lembar = document.getElementById(tombol?.getAttribute('aria-controls') ?? '');
    if (!tombol || !lembar) return;

    const atur = (buka) => {
        tombol.setAttribute('aria-expanded', String(buka));
        lembar.hidden = !buka;
        nav.classList.toggle('is-padat', buka || window.scrollY > window.innerHeight * 0.3);
        if (buka) lembar.querySelector('a')?.focus();
    };
    tombol.addEventListener('click', () => atur(tombol.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !lembar.hidden) {
            atur(false);
            tombol.focus();
        }
    });
    document.addEventListener('click', (e) => {
        if (!lembar.hidden && !lembar.contains(e.target) && !tombol.contains(e.target)) atur(false);
    });
}
