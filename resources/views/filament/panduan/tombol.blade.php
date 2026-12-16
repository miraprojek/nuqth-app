{{-- Tombol "Panduan & Contoh" + slide-over (SPEC §15A.6 butir 1). Tidak meninggalkan form yang sedang diisi.
     UI v2: di ≥ 1024 px tombol ini disembunyikan; pil topbar mengirim event nq-buka-panduan yang membuka slide-over yang sama. --}}
<div x-data="nqPanduan" x-on:keydown.escape.window="tutup()" x-on:nq-buka-panduan.window="buka()" class="nq-panduan" data-nq-panduan>
    <button type="button" class="nq-panduan-tombol" x-on:click="buka()" title="Panduan & Contoh" aria-label="Panduan & Contoh: {{ $judul }}" aria-haspopup="dialog">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4"/><path d="M12 17.3h.01"/></svg>
    </button>

    <template x-teleport="body">
        <div>
            <div class="nq-panduan-latar" x-show="terbuka" x-cloak x-on:click="tutup()"
                x-transition:enter="transition-opacity duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
            <aside class="nq-panduan-panel" x-show="terbuka" x-cloak role="dialog" aria-modal="true" aria-labelledby="nq-panduan-judul" x-ref="panel" tabindex="-1"
                x-transition:enter="transition duration-[250ms] ease-[cubic-bezier(0.22,1,0.36,1)]" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full">
                <div class="nq-panduan-kepala">
                    <div>
                        <div class="nq-redup" style="font-size:.75rem; font-weight:700">Panduan &amp; Contoh</div>
                        <h2 id="nq-panduan-judul">{{ $judul }}</h2>
                    </div>
                    <button type="button" class="nq-panduan-tombol" x-on:click="tutup()" aria-label="Tutup panduan">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </div>
                <div class="nq-panduan-isi">
                    @include($view)
                </div>
            </aside>
        </div>
    </template>
</div>
