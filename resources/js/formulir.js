/*
 * Perilaku formulir tanpa handler inline (CSP ketat, D-239). Didelegasikan ke document supaya tetap berlaku
 * setelah Livewire memorf halaman. Dipakai app.js (publik, portal) dan filament/admin.js (Profil panel).
 */
document.addEventListener('submit', async (e) => {
    const f = e.target;
    if (!(f instanceof HTMLFormElement)) return;

    if (f.dataset.nqKonfirmasi && !window.confirm(f.dataset.nqKonfirmasi)) {
        e.preventDefault();
        return;
    }

    if (f.dataset.nqKodeUrl) {
        e.preventDefault();
        window.location.assign(f.dataset.nqKodeUrl + '/' + encodeURIComponent(f.elements.kode.value.trim().toUpperCase()));
        return;
    }

    if ('nqPasskeyDaftar' in f.dataset) {
        e.preventDefault();
        const tombol = f.querySelector('button[type="submit"]');
        const galat = f.querySelector('[data-galat]');
        const teks = tombol.textContent;
        galat.hidden = true;
        tombol.disabled = true;
        tombol.textContent = 'Menunggu perangkat…';
        try {
            await window.nqPasskey('daftar', { opsiUrl: f.dataset.opsiUrl, simpanUrl: f.dataset.simpanUrl, nama: f.elements.nama.value || 'Perangkat' });
        } catch (err) {
            galat.textContent = err.message;
            galat.hidden = false;
            tombol.disabled = false;
            tombol.textContent = teks;
        }
    }
});
