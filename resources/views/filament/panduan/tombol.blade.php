{{-- Tombol "?" di kepala halaman (HP < 1024 px). Desktop memakai pil topbar. Keduanya mengirim event nq-buka-panduan
     ke slide-over bertab (filament.panduan.lembar, dirender di BODY_END semua halaman — Fase 12, D-130). --}}
<button type="button" class="nq-panduan-tombol" x-data x-on:click="window.dispatchEvent(new CustomEvent('nq-buka-panduan'))"
    title="Panduan, Pemandu AI & Tur" aria-label="Panduan & Contoh: {{ $judul }}" aria-haspopup="dialog" data-nq-tur="shell-panduan">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4"/><path d="M12 17.3h.01"/></svg>
</button>
