/* Kartu muncul bertahap saat masuk layar (IntersectionObserver; --i = urutan stagger dari server). */
export function pasangMunculKartu(reduksi) {
    const kartu = document.querySelectorAll('[data-nq-kartu-muncul]');
    if (!kartu.length) return;

    if (reduksi || !('IntersectionObserver' in window)) {
        kartu.forEach((k) => k.classList.add('is-tampak'));
        return;
    }

    const pengamat = new IntersectionObserver((entri) => {
        entri.forEach((e) => {
            if (e.isIntersecting) {
                e.target.classList.add('is-tampak');
                pengamat.unobserve(e.target);
            }
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });

    kartu.forEach((k) => pengamat.observe(k));
}
