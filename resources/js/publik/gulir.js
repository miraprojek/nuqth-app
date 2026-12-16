/*
 * Koreografi gulir: satu nilai --gy (px) di hero selama hero terlihat. CSS memakainya untuk foto (+0,42×),
 * awan (-0,38× + skala), awan atas (muncul), rel (memudar), bilah. Hanya transform/opacity; berhenti di luar hero.
 */
export function pasangGulir(hero) {
    let tertunda = false;
    let terakhir = -1;

    const perbarui = () => {
        tertunda = false;
        const y = Math.min(window.scrollY, hero.offsetHeight);
        if (y === terakhir) return;
        terakhir = y;
        hero.style.setProperty('--gy', y.toFixed(1));
    };

    window.addEventListener('scroll', () => {
        if (tertunda || window.scrollY > hero.offsetHeight + 200 && terakhir >= hero.offsetHeight) return;
        tertunda = true;
        requestAnimationFrame(perbarui);
    }, { passive: true });
    perbarui();
}
