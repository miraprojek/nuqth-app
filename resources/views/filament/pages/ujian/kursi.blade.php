<x-filament-panels::page>
    <div class="nq-akd nq-uj" x-on:keydown.escape.window="pilih = null"
        x-data="{ pilih: null, klik(id, ruang, no) { if (this.pilih === null || this.pilih === id) { this.pilih = this.pilih === id ? null : id; return; } this.$wire.tukar(this.pilih, ruang, no); this.pilih = null; } }">
        @if ($ruang->isEmpty())
            <x-nq.empty-state ikon="lokasi" judul="Belum ada ruang">Tetapkan ruang event di Ringkasan lebih dulu.</x-nq.empty-state>
        @else
            @if ($bisaSusun)
                <p class="nq-uj-catatan" aria-live="polite">
                    <span x-show="pilih === null">Klik peserta, lalu klik kursi tujuan untuk memindah atau menukar. Tekan Esc untuk batal.</span>
                    <span x-show="pilih !== null" x-cloak><x-nq.status jenis="info">Dipilih</x-nq.status> Klik kursi tujuan.</span>
                </p>
            @endif

            <div class="nq-uj-denah-daftar">
                @foreach ($ruang as $r)
                    @php $isi = $duduk[$r->ruang_id] ?? collect(); @endphp
                    <section class="nq-akd-lembar" aria-label="Denah {{ $r->ruang->nama }}" data-nq-tur="ujian-denah">
                        <div class="nq-akd-bilah">
                            <strong>{{ $r->ruang->nama }}</strong>
                            <span class="nq-uj-lencana">
                                @if ($r->jk_khusus)
                                    <x-nq.status :jenis="$r->jk_otomatis ? 'info' : 'netral'">{{ $r->jk_khusus->getLabel() }}{{ $r->jk_otomatis ? ' · otomatis' : '' }}</x-nq.status>
                                @endif
                                <span class="nq-ringkas-ket nq-angka">{{ $isi->count() }}/{{ $r->kapasitas() }}</span>
                            </span>
                        </div>
                        <div class="nq-uj-denah" style="grid-template-columns: repeat({{ $r->kolom }}, minmax(4.75rem, 1fr))" role="grid" aria-label="Kursi {{ $r->ruang->nama }}">
                            @for ($no = 1; $no <= $r->kapasitas(); $no++)
                                @php $p = $isi[$no] ?? null; @endphp
                                <button type="button" wire:key="kursi-{{ $r->ruang_id }}-{{ $no }}" role="gridcell"
                                    @class(['nq-uj-kursi', 'is-kosong' => $p === null])
                                    @if ($bisaSusun)
                                        x-bind:class="{ 'is-pilih': pilih === {{ $p?->id ?? 0 }} }"
                                        x-on:click="klik({{ $p?->id ?? 'null' }}, {{ $r->ruang_id }}, {{ $no }})"
                                    @else disabled @endif
                                    aria-label="Kursi {{ $no }}{{ $p ? ': '.$p->santri->nama.', '.$p->kelas->nama : ', kosong' }}">
                                    <span class="nq-uj-kursi-no nq-angka">{{ $no }}</span>
                                    @if ($p)
                                        <span class="nq-uj-kursi-nama">{{ \Illuminate\Support\Str::limit($p->santri->nama, 18) }}</span>
                                        <small>{{ $p->kelas->nama }}</small>
                                    @else
                                        <small>Kosong</small>
                                    @endif
                                </button>
                            @endfor
                        </div>
                    </section>
                @endforeach
            </div>

            @if ($belum->isNotEmpty())
                <section class="nq-akd-lembar" aria-label="Peserta belum berkursi">
                    <div class="nq-akd-bilah"><strong>Belum berkursi</strong><x-nq.status jenis="warn"><span class="nq-angka">{{ $belum->count() }}</span> peserta</x-nq.status></div>
                    <ul class="nq-uj-belum-kursi">
                        @foreach ($belum as $p)
                            <li>
                                <button type="button" @if ($bisaSusun) x-on:click="pilih = pilih === {{ $p->id }} ? null : {{ $p->id }}" x-bind:class="{ 'is-pilih': pilih === {{ $p->id }} }" @else disabled @endif>
                                    {{ $p->santri->nama }} <small>{{ $p->kelas->nama }} · {{ $p->santri->jk?->getLabel() }}</small>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif
    </div>
</x-filament-panels::page>
