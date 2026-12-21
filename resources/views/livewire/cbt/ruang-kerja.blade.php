{{-- Layar pengerjaan: tenang, tanpa gerak hias; status simpan selalu terlihat. Paket soal tidak memuat kunci. --}}
@php $label = ['pg' => 'Pilihan ganda', 'pg_kompleks' => 'Pilih semua yang benar', 'bs' => 'Benar atau salah', 'menjodohkan' => 'Menjodohkan', 'esai' => 'Uraian']; @endphp
<div x-data="cbtRuang(@js($awal))" x-on:keydown.window="tombol($event)" class="cbt-ruang cbt-ruang-baru" wire:key="kerja-{{ $p->id }}">
    <header class="cbt-kepala">
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold">{{ $ujian->mapel->nama }} · Soal <span class="nq-angka" x-text="aktif + 1"></span>/<span class="nq-angka">{{ count($soal) }}</span></p>
            <p class="cbt-simpan" :class="'cbt-simpan-' + simpan.jenis" role="status" aria-live="polite">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" x-show="simpan.jenis !== 'gagal'" d="M8.2 13.6 4.6 10l-1.2 1.2 4.8 4.8 9-9-1.2-1.2z"/><path fill="currentColor" x-show="simpan.jenis === 'gagal'" d="M10 2 1 18h18L10 2Zm-.75 6h1.5v4.5h-1.5V8Zm0 6h1.5v1.5h-1.5V14Z"/></svg>
                <span x-text="simpan.teks"></span>
            </p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" class="cbt-tombol cbt-penuh" x-show="bisaPenuh && !penuh" x-cloak x-on:click="mintaPenuh()">Layar penuh</button>
            <span class="cbt-waktu nq-angka" :class="{ 'cbt-waktu-awas': sisa <= 300 && sisa > 60, 'cbt-waktu-kritis': sisa <= 60 }" role="timer" aria-label="Sisa waktu">
                <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4v3.69l2.53 2.53-1.06 1.06-2.97-2.97V6h1.5Z"/></svg>
                <span x-text="jam"></span>
            </span>
        </div>
    </header>

    <div x-show="peringatan" x-cloak class="cbt-pita cbt-pita-awas" role="alert">
        <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2 1 18h18L10 2Zm-.75 6h1.5v4.5h-1.5V8Zm0 6h1.5v1.5h-1.5V14Z"/></svg>
        <span>Anda meninggalkan layar ujian. Peringatan <strong class="nq-angka" x-text="pelanggaran"></strong> dari <strong class="nq-angka" x-text="maks"></strong>; lewat dari itu jawaban dikumpulkan paksa.</span>
        <button type="button" class="cbt-tombol" x-on:click="peringatan = false; mintaPenuh()">Mengerti</button>
    </div>
    <div x-show="sisa <= 300 && sisa > 0" x-cloak class="cbt-pita cbt-pita-awas" role="status">
        <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm.75 4v3.69l2.53 2.53-1.06 1.06-2.97-2.97V6h1.5Z"/></svg>
        <span>Waktu hampir habis. Jawaban dikumpulkan otomatis saat waktu habis.</span>
    </div>

    <div class="cbt-isi">
        <section class="cbt-kartu cbt-soal">
            @foreach ($soal as $i => $s)
                <article x-show="aktif === {{ $i }}" @if ($i !== 0) x-cloak @endif data-soal="{{ $i }}" aria-label="Soal {{ $i + 1 }}">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-primary">Soal <span class="nq-angka">{{ $i + 1 }}</span></p>
                        <span class="cbt-jenis">{{ $label[$s['jenis']] }}</span>
                    </div>
                    <div class="cbt-tanya nq-soal-html">{!! $s['html'] !!}</div>

                    @switch($s['jenis'])
                        @case('pg')
                        @case('pg_kompleks')
                            @php $satu = $s['jenis'] === 'pg'; @endphp
                            <div class="cbt-opsi" role="{{ $satu ? 'radiogroup' : 'group' }}" aria-label="Pilihan jawaban soal {{ $i + 1 }}">
                                @foreach ($s['opsi'] as $o)
                                    <button type="button" role="{{ $satu ? 'radio' : 'checkbox' }}" class="cbt-pilih" :aria-checked="String(terpilih({{ $s['id'] }}, '{{ $o['k'] }}'))"
                                        :class="{ 'cbt-pilih-aktif': terpilih({{ $s['id'] }}, '{{ $o['k'] }}') }" x-on:click="{{ $satu ? 'pilih' : 'centang' }}({{ $s['id'] }}, '{{ $o['k'] }}')">
                                        <span class="cbt-huruf {{ $satu ? '' : 'cbt-huruf-kotak' }}">{{ $o['k'] }}</span>
                                        <span class="cbt-pilih-teks nq-soal-html">{!! $o['html'] !!}</span>
                                    </button>
                                @endforeach
                            </div>
                            @break
                        @case('bs')
                            <ol class="cbt-bs">
                                @foreach ($s['opsi'] as $o)
                                    <li>
                                        <div class="cbt-pilih-teks nq-soal-html">{!! $o['html'] !!}</div>
                                        <div class="cbt-bs-pilih" role="radiogroup" aria-label="Pernyataan {{ $loop->iteration }}">
                                            @foreach (['B' => 'Benar', 'S' => 'Salah'] as $v => $teks)
                                                <button type="button" role="radio" class="cbt-tombol" :aria-checked="String(pasangan({{ $s['id'] }}, '{{ $o['k'] }}') === '{{ $v }}')"
                                                    :class="{ 'cbt-tombol-utama': pasangan({{ $s['id'] }}, '{{ $o['k'] }}') === '{{ $v }}' }" x-on:click="pasangkan({{ $s['id'] }}, '{{ $o['k'] }}', '{{ $v }}')">{{ $teks }}</button>
                                            @endforeach
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                            @break
                        @case('menjodohkan')
                            <ol class="cbt-kanan" aria-label="Daftar pasangan">
                                @foreach ($s['kanan'] as $o)
                                    <li><span class="cbt-huruf">{{ $o['k'] }}</span><div class="nq-soal-html">{!! $o['html'] !!}</div></li>
                                @endforeach
                            </ol>
                            <div class="cbt-jodoh">
                                @foreach ($s['opsi'] as $o)
                                    <label class="cbt-jodoh-baris">
                                        <span class="cbt-pilih-teks nq-soal-html">{!! $o['html'] !!}</span>
                                        <select class="cbt-input" aria-label="Pasangan untuk pernyataan {{ $loop->iteration }}" :value="pasangan({{ $s['id'] }}, '{{ $o['k'] }}') || ''" x-on:change="pasangkan({{ $s['id'] }}, '{{ $o['k'] }}', $event.target.value)">
                                            <option value="">Pilih pasangan</option>
                                            @foreach ($s['kanan'] as $k)
                                                <option value="{{ $k['k'] }}">{{ $k['k'] }}. {{ \Illuminate\Support\Str::limit(\App\Support\Cbt\HtmlSoal::keTeks($k['html']), 60) }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                @endforeach
                            </div>
                            @break
                        @case('esai')
                            <textarea dir="auto" rows="8" class="cbt-input cbt-esai" maxlength="{{ \App\Support\Cbt\SkorCbt::MAKS_ESAI }}" aria-label="Jawaban soal {{ $i + 1 }}" placeholder="Tulis jawaban"
                                x-model="jawaban[{{ $s['id'] }}]" x-on:input="ubah({{ $s['id'] }})"></textarea>
                            <p class="mt-1 text-right text-xs text-ink-muted nq-angka" x-text="(jawaban[{{ $s['id'] }}] || '').length + ' / {{ \App\Support\Cbt\SkorCbt::MAKS_ESAI }}'"></p>
                            @break
                    @endswitch
                </article>
            @endforeach

            <footer class="cbt-kaki cbt-kaki-baru">
                <button type="button" class="cbt-tombol" x-on:click="ke(aktif - 1)" :disabled="aktif === 0" aria-label="Soal sebelumnya">
                    <svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M12.7 4.3 7 10l5.7 5.7 1.06-1.06L9.12 10l4.64-4.64z"/></svg><span class="cbt-lebar">Sebelumnya</span>
                </button>
                <button type="button" class="cbt-tombol" :class="{ 'cbt-tombol-ragu': ragu[soal[aktif].id] }" x-on:click="tandaiRagu()" :aria-pressed="String(!!ragu[soal[aktif].id])"><span x-text="ragu[soal[aktif].id] ? '? Ragu-ragu' : 'Ragu-ragu'"></span></button>
                <button type="button" class="cbt-tombol cbt-buka-nomor" x-on:click="nomor = !nomor" :aria-expanded="String(nomor)" aria-label="Daftar soal">Daftar<span class="cbt-lebar">&nbsp;soal</span></button>
                <button type="button" class="cbt-tombol cbt-tombol-utama" x-show="aktif < soal.length - 1" x-on:click="ke(aktif + 1)" aria-label="Soal berikutnya">
                    <span class="cbt-lebar">Berikutnya</span><svg viewBox="0 0 20 20" aria-hidden="true"><path fill="currentColor" d="M7.3 15.7 13 10 7.3 4.3 6.24 5.36 10.88 10l-4.64 4.64z"/></svg>
                </button>
                <button type="button" class="cbt-tombol cbt-tombol-utama" x-show="aktif === soal.length - 1" x-cloak x-on:click="konfirmasi = true">Selesai</button>
            </footer>
        </section>

        <aside class="cbt-kartu cbt-nav" :class="{ 'cbt-nav-buka': nomor }" aria-label="Daftar soal">
            <div class="flex items-center justify-between gap-2">
                <p class="text-sm font-semibold">Daftar soal</p>
                <p class="text-xs text-ink-muted nq-angka"><span x-text="jumlahDijawab"></span>/<span x-text="soal.length"></span> dijawab</p>
                <button type="button" class="cbt-tombol cbt-buka-nomor" x-on:click="nomor = false">Tutup</button>
            </div>
            <div class="cbt-nomor">
                <template x-for="(s, i) in soal" :key="s.id">
                    <button type="button" class="cbt-no nq-angka" x-on:click="ke(i); nomor = false"
                        :class="{ 'cbt-no-aktif': i === aktif, 'cbt-no-dijawab': terjawab(s.id) && !ragu[s.id], 'cbt-no-ragu': ragu[s.id] }" :aria-current="i === aktif ? 'step' : null"
                        :aria-label="'Soal ' + (i + 1) + (ragu[s.id] ? ', ragu-ragu' : (terjawab(s.id) ? ', sudah dijawab' : ', belum dijawab'))"><span x-text="i + 1"></span></button>
                </template>
            </div>
            <ul class="cbt-legenda">
                <li><span class="cbt-no cbt-no-dijawab" aria-hidden="true">✓</span> Dijawab</li>
                <li><span class="cbt-no cbt-no-ragu" aria-hidden="true">?</span> Ragu-ragu</li>
                <li><span class="cbt-no" aria-hidden="true"></span> Belum</li>
            </ul>
            <button type="button" class="cbt-tombol cbt-tombol-utama mt-4 w-full" x-on:click="nomor = false; konfirmasi = true">Kumpulkan jawaban</button>
        </aside>
    </div>

    <div x-show="konfirmasi" x-cloak class="cbt-lapis" role="dialog" aria-modal="true" aria-labelledby="judul-kumpul" x-on:keydown.escape.window="konfirmasi = false">
        <div class="cbt-kartu cbt-dialog" x-trap.noscroll="konfirmasi">
            <h2 id="judul-kumpul" class="text-lg font-bold">Kumpulkan jawaban?</h2>
            <p class="mt-2 text-sm"><span class="nq-angka font-semibold" x-text="soal.length - jumlahDijawab"></span> soal belum dijawab, <span class="nq-angka font-semibold" x-text="jumlahRagu"></span> ditandai ragu-ragu. Setelah dikumpulkan, jawaban tidak bisa diubah.</p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" class="cbt-tombol" x-on:click="konfirmasi = false">Periksa lagi</button>
                <button type="button" class="cbt-tombol cbt-tombol-utama" x-on:click="kumpulkan()" :disabled="mengumpulkan"><span x-text="mengumpulkan ? 'Mengumpulkan…' : 'Ya, kumpulkan'"></span></button>
            </div>
        </div>
    </div>

    <div x-show="status === 'dikunci' || terputus" x-cloak class="cbt-lapis" role="alertdialog" aria-modal="true" aria-label="Ujian dihentikan sementara">
        <div class="cbt-kartu cbt-dialog text-center">
            <div x-show="!terputus">
                <h2 class="text-lg font-bold">Ujian dikunci pengawas</h2>
                <p class="mt-1 text-sm text-ink-muted">Jawaban Anda aman. Hubungi pengawas; layar ini terbuka sendiri setelah dibuka.</p>
            </div>
            <div x-show="terputus">
                <h2 class="text-lg font-bold">Ujian aktif di perangkat lain</h2>
                <p class="mt-1 text-sm text-ink-muted">Login Anda direset atau dipakai di perangkat lain. Untuk melanjutkan di sini, masuk dengan token terbaru dari pengawas.</p>
                <a href="{{ route('cbt.ruang', ['peserta' => $p->id]) }}" class="cbt-tombol cbt-tombol-utama mt-4">Masuk lagi di sini</a>
            </div>
        </div>
    </div>
</div>
