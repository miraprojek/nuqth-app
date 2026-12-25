{{-- Slide-over bertab Fase 12 (D-130): Panduan (bila halaman punya konten) · Tanya Pemandu AI · Tur Interaktif.
     Dirender sekali per halaman di BODY_END; pil topbar & tombol "?" membukanya lewat event nq-buka-panduan.
     Pemandu: konteks halaman = token terenkripsi dari server; jawaban & tombol dibuat resources/js/pemandu.js. --}}
@php($tabAwal = $panduan !== null ? 'panduan' : 'pemandu')
<div x-data="nqPanduan('{{ $tabAwal }}')" x-on:keydown.escape.window="tutup()" x-on:nq-buka-panduan.window="buka($event.detail?.tab ?? null)"
    x-on:nq-tutup-panduan.window="tutup()" class="nq-panduan" data-nq-panduan>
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

                <div class="nq-panduan-tab" role="tablist" aria-label="Bagian panduan">
                    @if ($panduan !== null)
                        <button type="button" role="tab" id="nq-tab-panduan" class="nq-panduan-tab-panduan" aria-controls="nq-isi-panduan"
                            x-on:click="pilih('panduan')" :aria-selected="tab === 'panduan'" :tabindex="tab === 'panduan' ? 0 : -1">Panduan</button>
                    @endif
                    <button type="button" role="tab" id="nq-tab-pemandu" aria-controls="nq-isi-pemandu"
                        x-on:click="pilih('pemandu')" :aria-selected="tab === 'pemandu'" :tabindex="tab === 'pemandu' ? 0 : -1">
                        <span class="nq-panduan-tab-ai" aria-hidden="true">✦</span> Tanya Pemandu AI
                    </button>
                    <button type="button" role="tab" id="nq-tab-tur" aria-controls="nq-isi-tur"
                        x-on:click="pilih('tur')" :aria-selected="tab === 'tur'" :tabindex="tab === 'tur' ? 0 : -1">Tur</button>
                </div>

                @if ($panduan !== null)
                    <div class="nq-panduan-isi" id="nq-isi-panduan" role="tabpanel" aria-labelledby="nq-tab-panduan" x-show="tab === 'panduan'">
                        @if ($panduan['ringkas'] !== null)
                            {{-- Kalimat khusus halaman; penanda <strong> berasal dari Panduan::PETA, bukan masukan pengguna. --}}
                            <p data-nq-panduan-ringkas><strong>Di halaman ini:</strong> {!! $panduan['ringkas'] !!}</p>
                        @endif
                        @include($panduan['view'])
                    </div>
                @endif

                <div class="nq-panduan-isi nq-pemandu" id="nq-isi-pemandu" role="tabpanel" aria-labelledby="nq-tab-pemandu" x-show="tab === 'pemandu'" x-cloak data-nq-pemandu>
                    <p>Tanyakan di mana atau bagaimana melakukan sesuatu. Pemandu hanya menunjukkan menu yang boleh Anda buka dan <strong>tidak pernah</strong> menjalankan tindakan untuk Anda.</p>
                    <ol class="nq-pemandu-log" data-nq-pemandu-log aria-live="polite"></ol>
                    <div class="nq-pemandu-saran" aria-label="Contoh pertanyaan">
                        @foreach ($saran as $s)
                            <button type="button" data-nq-pemandu-saran>{{ $s }}</button>
                        @endforeach
                    </div>
                    @if ($pemanduAktif)
                        <form class="nq-pemandu-form" data-nq-pemandu-form data-url="{{ $urlPemandu }}" data-konteks="{{ $konteks }}">
                            <label for="nq-pemandu-tanya" class="sr-only">Pertanyaan untuk Pemandu AI</label>
                            <textarea id="nq-pemandu-tanya" name="pertanyaan" rows="2" maxlength="500" dir="auto" data-nq-pemandu-masukan
                                placeholder="Mis. di mana saya mengabsen kelas?"></textarea>
                            <button type="submit" class="nq-pemandu-kirim">Tanya</button>
                        </form>
                    @else
                        <x-nq.status jenis="netral">Pemandu AI dinonaktifkan admin</x-nq.status>
                    @endif
                </div>

                <div class="nq-panduan-isi nq-tur-daftar" id="nq-isi-tur" role="tabpanel" aria-labelledby="nq-tab-tur" x-show="tab === 'tur'" x-cloak>
                    <p>Tur menyorot bagian layar satu per satu. Tekan <kbd>Esc</kbd> kapan saja untuk berhenti.</p>
                    @forelse ($tur as $kunci => $sk)
                        <div class="nq-tur-baris">
                            <div>
                                <strong>{{ $sk['judul'] }}</strong>
                                <span class="nq-redup">{{ $sk['ringkas'] }} · <span class="nq-angka">{{ count($sk['langkah']) }}</span> langkah</span>
                            </div>
                            @if (isset($progres[$kunci]))
                                <x-nq.status :jenis="$progres[$kunci] === 'selesai' ? 'ok' : 'netral'">{{ $progres[$kunci] === 'selesai' ? 'Selesai' : 'Dilewati' }}</x-nq.status>
                            @endif
                            <button type="button" class="nq-tur-mulai" x-on:click="mulaiTur('{{ $kunci }}')">Mulai Tur Interaktif</button>
                        </div>
                    @empty
                        <x-nq.empty-state judul="Belum ada tur untuk peran Anda" ikon="kosong">Gunakan tab Panduan atau Tanya Pemandu AI.</x-nq.empty-state>
                    @endforelse
                </div>
            </aside>
        </div>
    </template>
</div>
