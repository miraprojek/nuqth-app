<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        @if ($daftar->isEmpty())
            <x-nq.empty-state ikon="kalender" judul="Belum ada jadwal yang bisa dinilai">Jadwal tulis muncul di sini bila Anda panitia, korektornya, atau pengampu mapelnya.</x-nq.empty-state>
        @else
            <nav class="nq-uj-pil-hari" aria-label="Pilih jadwal" data-nq-tur="ujian-nilai-jadwal">
                @foreach ($daftar as $j)
                    <button type="button" wire:key="pil-{{ $j->id }}" wire:click="$set('jadwal', {{ $j->id }})" @class(['is-aktif' => $jadwalAktif?->id === $j->id]) aria-pressed="{{ $jadwalAktif?->id === $j->id ? 'true' : 'false' }}">
                        {{ $j->mapel->nama }} · tk {{ $j->tingkat }}
                        @if ($j->nilai_dikunci_pada)<small> · terkunci</small>@endif
                    </button>
                @endforeach
            </nav>

            <nav class="nq-uj-pil-hari" aria-label="Tampilan">
                @foreach (['nilai' => 'Input nilai', 'statistik' => 'Statistik & remedial', 'analisis' => 'Analisis butir', 'leger' => 'Leger rombel'] as $k => $label)
                    @continue($k === 'leger' && ! \App\Filament\Support\Aksi::bisa('ujian_event.view'))
                    <button type="button" wire:click="$set('tab', '{{ $k }}')" @class(['is-aktif' => $tab === $k]) aria-pressed="{{ $tab === $k ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </nav>

            @if ($tab === 'nilai' && $jadwalAktif)
                <div wire:key="grid-{{ $jadwalAktif->id }}-{{ $bolehTulis ? 'b' : 'k' }}" x-data="nqGridNilai({ boleh: @js($bolehTulis) })"
                    x-on:keydown.ctrl.s.prevent.window="simpanSekarang()" class="nq-akd-lembar" data-nq-tur="ujian-nilai-grid">
                    <div class="nq-akd-bilah">
                        <div class="nq-akd-info">
                            <strong>{{ $jadwalAktif->mapel->nama }} · tingkat {{ $jadwalAktif->tingkat }}</strong>
                            <span>KKM <span class="nq-angka">{{ $jadwalAktif->mapel->kkm }}</span></span>
                            <span><span class="nq-angka">{{ $hasil->whereNotNull('nilai')->count() }}/{{ $baris->count() }}</span> bernilai</span>
                        </div>
                        @if (! $bolehTulis)
                            <x-nq.status jenis="info">Terkunci {{ $jadwalAktif->nilai_dikunci_pada->translatedFormat('d M H.i') }}</x-nq.status>
                        @else
                            <div class="nq-akd-simpan" role="status" aria-live="polite" :data-status="status">
                                <span x-text="teks">Semua tersimpan</span>
                                <x-filament::button size="sm" color="gray" x-on:click="simpanSekarang()" x-bind:disabled="jumlahKotor === 0">Simpan semua</x-filament::button>
                            </div>
                        @endif
                    </div>
                    <div class="nq-akd-gulir" role="region" aria-label="Lembar nilai ujian tulis" tabindex="-1">
                        <table class="nq-akd-tabel" role="grid">
                            <thead><tr><th scope="col" class="nq-akd-no">No</th><th scope="col" class="nq-akd-nama">Peserta</th><th scope="col">Kehadiran</th><th scope="col" class="nq-akd-num">Nilai</th><th scope="col">Jawaban PG</th></tr></thead>
                            <tbody>
                                @foreach ($baris as $r => $p)
                                    @php $h = $hasil[$p->id] ?? null; $v = $h?->nilai; @endphp
                                    <tr wire:key="n-{{ $p->id }}">
                                        <td class="nq-akd-no nq-angka">{{ $r + 1 }}</td>
                                        <th scope="row" class="nq-akd-nama"><span class="nq-akd-santri">{{ $p->santri->nama }}</span><span class="nq-kode">{{ $p->no_peserta }} · {{ $p->kelas->nama }}</span></th>
                                        <td>@if ($h?->kehadiran)<x-nq.status :jenis="$h->kehadiran->lencana()">{{ $h->kehadiran->getLabel() }}@if ($h->susulan_status === 'selesai') · susulan @endif</x-nq.status>@else <small>belum dicatat</small> @endif</td>
                                        <td class="nq-akd-sel">
                                            <input type="text" inputmode="decimal" autocomplete="off" spellcheck="false" class="nq-akd-input nq-angka"
                                                value="{{ $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',') }}"
                                                data-r="{{ $r }}" data-c="0" data-santri="{{ $p->id }}" data-komponen="n" aria-label="Nilai {{ $p->santri->nama }}"
                                                @if (! $bolehTulis) readonly tabindex="-1" @endif
                                                x-on:focus="fokus($event)" x-on:input="ubah($event)" x-on:keydown="tombol($event)" x-on:blur="lepas($event)">
                                        </td>
                                        <td><span class="nq-kode">{{ $h?->jawaban_json ? count($h->jawaban_json).' butir' : '—' }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif ($tab === 'statistik' && $statistik)
                @php $s = $statistik; $maks = max(1, max($s['histogram'])); @endphp
                <div class="nq-uj-bento">
                    <x-nq.ringkas-angka label="Rata-rata" :nilai="$s['rata'] === null ? '—' : number_format($s['rata'], 1, ',', '.')" :ket="'median '.($s['median'] === null ? '—' : number_format($s['median'], 1, ',', '.')).' · SB '.($s['sd'] === null ? '—' : number_format($s['sd'], 1, ',', '.'))" />
                    <x-nq.ringkas-angka label="Rentang" :nilai="$s['n'] ? number_format($s['min'], 0).'–'.number_format($s['max'], 0) : '—'" :ket="$s['n'].' peserta bernilai'" />
                    <x-nq.ringkas-angka label="Tuntas KKM {{ $s['kkm'] }}" :nilai="$s['tuntas'].'/'.$s['n']">
                        <x-nq.progres :nilai="$s['n'] ? $s['tuntas'] / $s['n'] * 100 : 0" :jenis="$s['n'] && $s['tuntas'] / $s['n'] >= 0.75 ? 'ok' : 'warn'" label="Ketuntasan" />
                    </x-nq.ringkas-angka>
                </div>
                <section class="nq-akd-lembar" aria-label="Histogram nilai">
                    <div class="nq-akd-bilah"><strong>Sebaran nilai</strong></div>
                    <ol class="nq-uj-histo">
                        @foreach ($s['histogram'] as $i => $jml)
                            <li title="{{ $i * 10 }}–{{ $i === 9 ? 100 : $i * 10 + 9 }}: {{ $jml }} peserta" @class(['is-bawah' => ($i + 1) * 10 <= $s['kkm']])>
                                <span class="nq-uj-histo-batang" style="--t: {{ round($jml / $maks * 100) }}%"></span>
                                <span class="nq-angka">{{ $jml }}</span><small>{{ $i * 10 }}</small>
                            </li>
                        @endforeach
                    </ol>
                    @foreach ($s['insight'] as $kalimat)<p class="nq-uj-catatan">{{ $kalimat }}</p>@endforeach
                </section>
                <div class="nq-uj-bento">
                    @foreach (['remedial' => 'Remedial (di bawah KKM)', 'pengayaan' => 'Pengayaan (tuntas)'] as $k => $judul)
                        <section class="nq-akd-lembar" aria-label="{{ $judul }}">
                            <div class="nq-akd-bilah"><strong>{{ $judul }}</strong><span class="nq-angka">{{ count($s[$k]) }}</span></div>
                            <table class="nq-uj-tabel">
                                <tbody>
                                    @forelse ($s[$k] as $b)
                                        <tr wire:key="{{ $k }}-{{ $b['id'] }}"><td>{{ $b['nama'] }} <small>{{ $b['kelas'] }}</small></td><td class="nq-angka">{{ number_format($b['nilai'], 1, ',', '.') }}</td>
                                            <td>@if ($k === 'remedial' && $bolehRemedial)<button type="button" class="nq-uj-taut" wire:click="mountAction('remedial', { id: {{ $b['id'] }} })">Catat remedial</button>@endif</td></tr>
                                    @empty
                                        <tr><td colspan="3"><small>Tidak ada.</small></td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </section>
                    @endforeach
                </div>
            @elseif ($tab === 'analisis' && $jadwalAktif)
                @php $a = $jadwalAktif->analisis_json; @endphp
                <section class="nq-akd-lembar" aria-label="Analisis butir">
                    <div class="nq-akd-bilah"><strong>Analisis butir PG</strong>
                        @if ($a)<span>KR-20 <span class="nq-angka">{{ $a['reliabilitas'] === null ? '—' : number_format($a['reliabilitas'], 2, ',', '.') }}</span> · <span class="nq-angka">{{ $a['peserta'] }}</span> peserta · {{ $jadwalAktif->analisis_pada->translatedFormat('d M H.i') }}</span>@endif
                    </div>
                    @if (! $a)
                        <x-nq.empty-state ikon="kosong" judul="Belum dianalisis">Isi kunci PG pada naskah, impor nilai dengan kolom Jawaban, lalu tekan Analisis butir.</x-nq.empty-state>
                    @else
                        <table class="nq-uj-tabel">
                            <thead><tr><th scope="col" class="nq-angka">No</th><th scope="col" class="nq-angka">P</th><th scope="col">Kesukaran</th><th scope="col" class="nq-angka">D</th><th scope="col">Daya beda</th><th scope="col">Pengecoh (%)</th><th scope="col">Rekomendasi</th></tr></thead>
                            <tbody>
                                @foreach ($a['butir'] as $b)
                                    <tr wire:key="butir-{{ $b['nomor'] }}">
                                        <td class="nq-angka">{{ $b['nomor'] }}</td>
                                        <td class="nq-angka">{{ $b['p'] === null ? '—' : number_format($b['p'], 2, ',', '.') }}</td><td>{{ $b['kesukaran'] ?? '—' }}</td>
                                        <td class="nq-angka">{{ $b['d'] === null ? '—' : number_format($b['d'], 2, ',', '.') }}</td><td>{{ $b['pembeda'] ?? '—' }}</td>
                                        <td><span class="nq-kode">@foreach ($b['pengecoh'] as $o){{ $o['k'] }}{{ $o['kunci'] ? '*' : '' }} {{ $o['persen'] }}@if (! $loop->last) · @endif @endforeach</span></td>
                                        <td><x-nq.status :jenis="match ($b['rekomendasi']) { 'Diterima' => 'ok', 'Ganti soal' => 'danger', 'Revisi soal' => 'warn', default => 'info' }">{{ $b['rekomendasi'] }}</x-nq.status></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            @elseif ($tab === 'leger' && $leger)
                <nav class="nq-uj-pil-hari" aria-label="Pilih rombel">
                    @foreach ($daftarKelas as $k)
                        <button type="button" wire:key="k-{{ $k->id }}" wire:click="$set('kelas', {{ $k->id }})" @class(['is-aktif' => $kelasAktif?->id === $k->id])>{{ $k->nama }}</button>
                    @endforeach
                </nav>
                <section class="nq-akd-lembar" aria-label="Leger {{ $kelasAktif?->nama }}">
                    <div class="nq-akd-gulir" role="region" aria-label="Leger" tabindex="0">
                        <table class="nq-akd-tabel">
                            <thead><tr><th scope="col">No peserta</th><th scope="col" class="nq-akd-nama">Nama</th>@foreach ($leger['mapel'] as $m)<th scope="col" class="nq-akd-num">{{ $m['nama'] }}</th>@endforeach<th scope="col" class="nq-akd-num">Rata-rata</th><th scope="col" class="nq-akd-num">Peringkat</th></tr></thead>
                            <tbody>
                                @foreach ($leger['baris'] as $b)
                                    <tr><td class="nq-kode">{{ $b['no'] }}</td><th scope="row" class="nq-akd-nama">{{ $b['nama'] }}</th>
                                        @foreach ($leger['mapel'] as $m)@php $v = $b['nilai'][$m['id']] ?? null; @endphp<td class="nq-akd-num nq-angka">{{ is_float($v) ? number_format($v, 1, ',', '.') : ($v ?? '—') }}</td>@endforeach
                                        <td class="nq-akd-num nq-angka">{{ $b['rata'] === null ? '—' : number_format($b['rata'], 2, ',', '.') }}</td><td class="nq-akd-num nq-angka">{{ $b['peringkat'] ?? '—' }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="nq-uj-catatan">I = izin, S = sakit, A = alpa. Peringkat dari rata-rata nilai ujian tulis yang ada.</p>
                </section>
            @endif
        @endif
    </div>
</x-filament-panels::page>
