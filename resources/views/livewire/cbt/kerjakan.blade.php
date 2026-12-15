@php
    $ujian = $this->ujian;
    $peserta = $this->peserta;
    $soal = $this->soal;
    $label = ['pg' => 'Pilihan ganda', 'pg_kompleks' => 'Pilih semua yang benar', 'isian' => 'Isian singkat', 'esai' => 'Uraian', 'menjodohkan' => 'Menjodohkan'];
@endphp

<div>
@if ($selesai)
    <main class="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center px-4 text-center">
        <div class="cbt-kartu cbt-selesai w-full p-8">
            <div class="cbt-selesai-lencana" aria-hidden="true">
                <svg viewBox="0 0 48 48"><path d="M14 25 l7 7 l14 -15" /></svg>
            </div>
            <h1 class="mt-4 text-xl font-bold">Jawaban sudah terkumpul</h1>
            <p class="mt-1 text-sm text-ink-muted">{{ $ujian->judul }} · {{ $ujian->mapel?->nama }}</p>
            @if ($ujian->tampilkan_nilai && ! $peserta->perlu_koreksi && $peserta->nilai !== null)
                <p class="mt-6 text-sm text-ink-muted">Nilai</p>
                <p class="nq-angka text-5xl font-bold text-primary">{{ number_format((float) $peserta->nilai, 0) }}</p>
            @elseif ($peserta->perlu_koreksi)
                <p class="mt-4 text-sm text-ink-muted">Nilai akhir diumumkan setelah jawaban uraian dikoreksi {{ mb_strtolower(istilah('ustadz')) }}.</p>
            @endif
            <a href="{{ route('cbt.masuk') }}" class="cbt-tombol mt-6 inline-flex">Kembali ke halaman masuk</a>
        </div>
    </main>
@else
    <div
        x-data="cbtUjian({
            soal: @js(array_map(fn ($s) => ['id' => $s['id'], 'jenis' => $s['jenis']], $soal)),
            jawaban: @js((object) $jawabanAwal),
            ragu: @js((object) $raguAwal),
            sisa: @js($peserta->sisaDetik()),
            status: @js($peserta->status->value),
        })"
        x-on:keydown.window="tombol($event)"
        class="cbt-ruang"
    >
        {{-- Kepala: identitas, waktu, status simpan --}}
        <header class="cbt-kepala">
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold">{{ $ujian->judul }}</p>
                <p class="truncate text-xs text-ink-muted">{{ $ujian->mapel?->nama }} · {{ $peserta->santri?->nama }} · <span class="nq-kode">{{ $peserta->santri?->nis }}</span></p>
            </div>
            <div class="flex items-center gap-2">
                <span class="cbt-simpan" :class="'cbt-simpan-' + simpanStatus" role="status" aria-live="polite">
                    <template x-if="simpanStatus === 'menyimpan'"><span class="cbt-titik" aria-hidden="true"></span></template>
                    <template x-if="simpanStatus === 'tersimpan'"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M8.2 13.6 4.6 10l-1.2 1.2 4.8 4.8 9-9-1.2-1.2z"/></svg></template>
                    <template x-if="simpanStatus === 'gagal'"><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.75 4.5h1.5v5h-1.5v-5Zm0 6.5h1.5v1.5h-1.5V13Z"/></svg></template>
                    <span x-text="simpanTeks"></span>
                </span>
                <span class="cbt-waktu nq-angka" :class="{ 'cbt-waktu-awas': sisa <= 300 && sisa > 60, 'cbt-waktu-kritis': sisa <= 60 }" role="timer" aria-label="Sisa waktu">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4v3.69l2.53 2.53-1.06 1.06-2.97-2.97V6h1.5Z"/></svg>
                    <span x-text="jam"></span>
                </span>
            </div>
        </header>

        {{-- Peringatan pindah tab: tidak menghalangi, hilang sendiri --}}
        <div x-show="peringatanTab" x-cloak x-transition.opacity.duration.200ms class="cbt-pita cbt-pita-awas" role="alert">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2 1 18h18L10 2Zm-.75 6h1.5v4.5h-1.5V8Zm0 6h1.5v1.5h-1.5V14Z"/></svg>
            <span>Anda meninggalkan layar ujian. Kejadian ini tercatat dan terlihat oleh pengawas.</span>
        </div>
        <div x-show="!daring" x-cloak x-transition.opacity.duration.200ms class="cbt-pita cbt-pita-bahaya" role="alert">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.75 4.5h1.5v5h-1.5v-5Zm0 6.5h1.5v1.5h-1.5V13Z"/></svg>
            <span>Koneksi terputus. Jawaban disimpan sementara di perangkat dan dikirim ulang otomatis.</span>
        </div>

        <div class="cbt-isi">
            {{-- Kartu soal --}}
            <section class="cbt-kartu cbt-soal" aria-live="polite">
                @foreach ($soal as $i => $s)
                    <article x-show="aktif === {{ $i }}" @if ($i !== 0) x-cloak @endif wire:key="soal-{{ $s['id'] }}" class="cbt-soal-isi">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-primary">Soal <span class="nq-angka">{{ $i + 1 }}</span> <span class="font-normal text-ink-muted">dari <span class="nq-angka">{{ count($soal) }}</span></span></p>
                            <span class="cbt-jenis">{{ $label[$s['jenis']] ?? '' }}</span>
                        </div>

                        <div class="cbt-tanya {{ $s['arab'] ? 'cbt-tanya-arab' : '' }}" dir="{{ $s['arah'] }}" @if ($s['arab']) lang="ar" @endif>{!! $s['html'] !!}</div>

                        @switch($s['jenis'])
                            @case('pg')
                                <div class="cbt-opsi" role="radiogroup">
                                    @foreach ($s['opsi'] as $o)
                                        <button type="button" role="radio" class="cbt-pilih"
                                            :aria-checked="String(jawaban[{{ $s['id'] }}] == {{ $o['id'] }})"
                                            :class="{ 'cbt-pilih-aktif': jawaban[{{ $s['id'] }}] == {{ $o['id'] }} }"
                                            x-on:click="pilih({{ $s['id'] }}, {{ $o['id'] }})">
                                            <span class="cbt-huruf">{{ $o['huruf'] }}</span>
                                            <span class="cbt-pilih-teks" dir="{{ $o['arah'] }}">{!! $o['html'] !!}</span>
                                        </button>
                                    @endforeach
                                </div>
                                @break
                            @case('pg_kompleks')
                                <div class="cbt-opsi">
                                    @foreach ($s['opsi'] as $o)
                                        <button type="button" role="checkbox" class="cbt-pilih"
                                            :aria-checked="String(termasuk({{ $s['id'] }}, {{ $o['id'] }}))"
                                            :class="{ 'cbt-pilih-aktif': termasuk({{ $s['id'] }}, {{ $o['id'] }}) }"
                                            x-on:click="centang({{ $s['id'] }}, {{ $o['id'] }})">
                                            <span class="cbt-huruf cbt-huruf-kotak">{{ $o['huruf'] }}</span>
                                            <span class="cbt-pilih-teks" dir="{{ $o['arah'] }}">{!! $o['html'] !!}</span>
                                        </button>
                                    @endforeach
                                </div>
                                @break
                            @case('isian')
                                <input type="text" dir="auto" class="cbt-input cbt-isian" maxlength="200" placeholder="Tulis jawaban singkat…"
                                    x-model="jawaban[{{ $s['id'] }}]" x-on:input="ketik({{ $s['id'] }})" x-on:blur="kirim({{ $s['id'] }})">
                                @break
                            @case('esai')
                                <textarea dir="auto" rows="8" class="cbt-input cbt-esai" maxlength="10000" placeholder="Tulis jawaban uraian…"
                                    x-model="jawaban[{{ $s['id'] }}]" x-on:input="ketik({{ $s['id'] }})" x-on:blur="kirim({{ $s['id'] }})"></textarea>
                                <p class="mt-1 text-right text-xs text-ink-muted nq-angka" x-text="(jawaban[{{ $s['id'] }}] || '').length + ' karakter'"></p>
                                @break
                            @case('menjodohkan')
                                <div class="cbt-jodoh">
                                    @foreach ($s['opsi'] as $o)
                                        <label class="cbt-jodoh-baris">
                                            <span class="cbt-pilih-teks" dir="{{ $o['arah'] }}">{!! $o['html'] !!}</span>
                                            <select class="cbt-input" x-on:change="jodohkan({{ $s['id'] }}, {{ $o['id'] }}, $event.target.value)"
                                                x-init="$el.value = (jawaban[{{ $s['id'] }}] || {})[{{ $o['id'] }}] ?? ''">
                                                <option value="">— pilih pasangan —</option>
                                                @foreach ($s['pasangan'] as $pg)
                                                    <option value="{{ $pg['id'] }}">{!! $pg['html'] !!}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    @endforeach
                                </div>
                                @break
                        @endswitch
                    </article>
                @endforeach

                <footer class="cbt-kaki">
                    <button type="button" class="cbt-tombol" x-on:click="ke(aktif - 1)" :disabled="aktif === 0">
                        <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M12.7 4.3 7 10l5.7 5.7 1.06-1.06L9.12 10l4.64-4.64z"/></svg>
                        Sebelumnya
                    </button>
                    <button type="button" class="cbt-tombol" :class="{ 'cbt-tombol-ragu': ragu[soal[aktif].id] }" x-on:click="tandaiRagu()" :aria-pressed="String(!!ragu[soal[aktif].id])">
                        <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.1 12.8a1 1 0 1 1 0-2 1 1 0 0 1 0 2Zm1.3-4.6c-.6.4-.7.6-.7 1.1v.3H9.3v-.4c0-1 .4-1.5 1.1-2 .6-.4.8-.6.8-1.1 0-.5-.4-.9-1.1-.9-.7 0-1.2.4-1.2 1.1H7.4C7.4 6.8 8.5 6 10.1 6c1.6 0 2.6.8 2.6 2.1 0 .9-.5 1.5-1.3 2.1Z"/></svg>
                        <span x-text="ragu[soal[aktif].id] ? 'Ragu-ragu' : 'Tandai ragu'"></span>
                    </button>
                    <template x-if="aktif < soal.length - 1">
                        <button type="button" class="cbt-tombol cbt-tombol-utama" x-on:click="ke(aktif + 1)">
                            Berikutnya
                            <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M7.3 15.7 13 10 7.3 4.3 6.24 5.36 10.88 10l-4.64 4.64z"/></svg>
                        </button>
                    </template>
                    <template x-if="aktif === soal.length - 1">
                        <button type="button" class="cbt-tombol cbt-tombol-utama" x-on:click="konfirmasi = true">Selesai</button>
                    </template>
                </footer>
            </section>

            {{-- Navigasi nomor soal --}}
            <aside class="cbt-kartu cbt-nav" aria-label="Navigasi nomor soal">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-semibold">Nomor soal</p>
                    <p class="text-xs text-ink-muted nq-angka"><span x-text="jumlahDijawab"></span>/<span x-text="soal.length"></span> dijawab</p>
                </div>
                <div class="cbt-nomor">
                    <template x-for="(s, i) in soal" :key="s.id">
                        <button type="button" class="cbt-no nq-angka" x-on:click="ke(i)"
                            :class="{ 'cbt-no-aktif': i === aktif, 'cbt-no-dijawab': terjawab(s.id) && !ragu[s.id], 'cbt-no-ragu': ragu[s.id] }"
                            :aria-current="i === aktif ? 'step' : null"
                            :aria-label="'Soal ' + (i + 1) + (ragu[s.id] ? ', ragu-ragu' : (terjawab(s.id) ? ', sudah dijawab' : ', belum dijawab'))">
                            <span x-text="i + 1"></span>
                        </button>
                    </template>
                </div>
                <ul class="cbt-legenda">
                    <li><span class="cbt-no cbt-no-dijawab" aria-hidden="true">✓</span> Dijawab</li>
                    <li><span class="cbt-no cbt-no-ragu" aria-hidden="true">?</span> Ragu-ragu</li>
                    <li><span class="cbt-no" aria-hidden="true"></span> Belum</li>
                </ul>
                <button type="button" class="cbt-tombol cbt-tombol-utama mt-4 w-full" x-on:click="konfirmasi = true">Selesai ujian</button>
                <p class="mt-2 text-xs text-ink-muted">Pintasan: ← → pindah soal, A–E memilih jawaban.</p>
            </aside>
        </div>

        {{-- Konfirmasi selesai --}}
        <div x-show="konfirmasi" x-cloak class="cbt-lapis" x-transition.opacity.duration.200ms role="dialog" aria-modal="true" aria-labelledby="judul-selesai">
            <div class="cbt-kartu cbt-dialog" x-on:click.outside="konfirmasi = false" x-trap.noscroll="konfirmasi">
                <h2 id="judul-selesai" class="text-lg font-bold">Kumpulkan jawaban?</h2>
                <p class="mt-2 text-sm">
                    <span class="nq-angka font-semibold" x-text="soal.length - jumlahDijawab"></span> soal belum dijawab,
                    <span class="nq-angka font-semibold" x-text="jumlahRagu"></span> ditandai ragu-ragu.
                    Setelah dikumpulkan, jawaban tidak bisa diubah.
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="cbt-tombol" x-on:click="konfirmasi = false">Periksa lagi</button>
                    <button type="button" class="cbt-tombol cbt-tombol-utama" x-on:click="kumpulkan()" :disabled="mengumpulkan">
                        <span x-text="mengumpulkan ? 'Mengumpulkan…' : 'Ya, kumpulkan'"></span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Dijeda pengawas / sesi pindah perangkat --}}
        <div x-show="status === 'dijeda' || !sesiSah" x-cloak class="cbt-lapis" x-transition.opacity.duration.200ms role="alertdialog" aria-modal="true">
            <div class="cbt-kartu cbt-dialog text-center">
                <div class="cbt-jeda-ikon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="currentColor" d="M8 5h3v14H8zM13 5h3v14h-3z"/></svg>
                </div>
                <template x-if="status === 'dijeda'">
                    <div>
                        <h2 class="mt-3 text-lg font-bold">Ujian dijeda pengawas</h2>
                        <p class="mt-1 text-sm text-ink-muted">Waktu berhenti selama jeda. Tunggu sampai pengawas melanjutkan.</p>
                    </div>
                </template>
                <template x-if="status !== 'dijeda' && !sesiSah">
                    <div>
                        <h2 class="mt-3 text-lg font-bold">Sesi berpindah perangkat</h2>
                        <p class="mt-1 text-sm text-ink-muted">Login Anda direset atau dipakai di perangkat lain. Silakan masuk kembali.</p>
                        <a href="{{ route('cbt.masuk') }}" class="cbt-tombol cbt-tombol-utama mt-4 inline-flex">Masuk kembali</a>
                    </div>
                </template>
            </div>
        </div>
    </div>
@endif
</div>
