{{-- Pil "Panduan & Contoh" di topbar (UI v2). Hanya mengirim event; slide-over milik halaman (filament.panduan.tombol)
     yang mendengarkannya. Disembunyikan CSS kecuali halaman punya konten panduan (body:has([data-nq-panduan])). --}}
<button type="button" class="nq-panduan-pil" data-nq-tur="shell-panduan" x-data x-on:click="window.dispatchEvent(new CustomEvent('nq-buka-panduan'))" aria-haspopup="dialog" title="Panduan & Contoh">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4"/><path d="M12 17.3h.01"/></svg>
    <span class="nq-panduan-pil-teks">Panduan &amp; Contoh</span>
</button>
