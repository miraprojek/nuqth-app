<x-filament-panels::page>
    <div class="nq-akd" @if ($aktif) wire:poll.5s.visible @endif>
        <div class="nq-akd-lembar">
            <div class="nq-akd-bilah">
                <div class="nq-akd-info">
                    <strong>{{ $ujian->mapel?->nama }} · {{ $ujian->jenis->getLabel() }} · {{ $ujian->durasi_menit }} menit</strong>
                    <span>{{ $ujian->mulai?->translatedFormat('d M H.i') ?? 'Kapan saja' }} – {{ $ujian->selesai?->translatedFormat('d M H.i') ?? 'tanpa batas' }}</span>
                    <x-filament::badge :color="$ujian->status->getColor()">{{ $ujian->status->getLabel() }}</x-filament::badge>
                </div>
                @if ($aktif && $ujian->token)
                    <div style="display:flex; align-items:center; gap:.75rem">
                        <span style="color:var(--nuqth-ink-muted); font-size:.8125rem">Token ujian</span>
                        <span class="nq-kode" style="font-size:1.75rem; font-weight:700; letter-spacing:.2em; color:var(--nuqth-primary)">{{ $ujian->token }}</span>
                    </div>
                @endif
            </div>
            <div style="display:flex; gap:.5rem; flex-wrap:wrap; padding:.75rem 1rem">
                <x-nq.status jenis="netral">○ Belum masuk <span class="nq-angka">{{ $ringkas['belum'] ?? 0 }}</span></x-nq.status>
                <x-nq.status jenis="info">▶ Mengerjakan <span class="nq-angka">{{ $ringkas['mengerjakan'] ?? 0 }}</span></x-nq.status>
                <x-nq.status jenis="warn">⏸ Dijeda <span class="nq-angka">{{ $ringkas['dijeda'] ?? 0 }}</span></x-nq.status>
                <x-nq.status jenis="ok">✓ Selesai <span class="nq-angka">{{ $ringkas['selesai'] ?? 0 }}</span></x-nq.status>
            </div>
        </div>

        <div class="nq-akd-lembar">
            <div class="nq-akd-bilah"><strong>Peserta</strong>@if ($aktif)<span style="font-size:.75rem; color:var(--nuqth-ink-muted)">Diperbarui otomatis tiap 5 detik</span>@endif</div>
            @if ($peserta->isEmpty())
                <x-nq.empty-state ikon="orang" judul="Belum ada peserta">Terbitkan ujian untuk membuat daftar peserta dari anggota kelas.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead>
                            <tr>
                                <th>{{ istilah('santri') }}</th>
                                <th>Kelas</th>
                                <th>Status</th>
                                <th class="nq-akd-num">Sisa</th>
                                <th class="nq-akd-num">Pindah tab</th>
                                <th class="nq-akd-num">Nilai</th>
                                @if ($bolehAwasi && $aktif)<th></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($peserta as $p)
                                @php $sisa = $p->sisaDetik(); @endphp
                                <tr wire:key="p-{{ $p->id }}">
                                    <td>{{ $p->santri?->nama }} <span class="nq-kode" style="color:var(--nuqth-ink-muted)">{{ $p->santri?->nis }}</span></td>
                                    <td>{{ $p->kelas?->nama }}</td>
                                    <td>
                                        @switch($p->status)
                                            @case(\App\Enums\StatusPeserta::Mengerjakan) <x-nq.status jenis="info">▶ Mengerjakan</x-nq.status> @break
                                            @case(\App\Enums\StatusPeserta::Dijeda) <x-nq.status jenis="warn">⏸ Dijeda</x-nq.status> @break
                                            @case(\App\Enums\StatusPeserta::Selesai) <x-nq.status jenis="ok">✓ Selesai</x-nq.status> @break
                                            @default <x-nq.status jenis="netral">○ Belum masuk</x-nq.status>
                                        @endswitch
                                    </td>
                                    <td class="nq-akd-num nq-angka">{{ $p->batas_pada && $p->status !== \App\Enums\StatusPeserta::Selesai ? sprintf('%02d:%02d', intdiv($sisa, 60), $sisa % 60) : '—' }}</td>
                                    <td class="nq-akd-num">
                                        @if ($p->pindah_tab > 0)
                                            <x-nq.status jenis="warn">⚠ <span class="nq-angka">{{ $p->pindah_tab }}</span>×</x-nq.status>
                                        @else
                                            <span class="nq-angka" style="color:var(--nuqth-ink-muted)">0</span>
                                        @endif
                                    </td>
                                    <td class="nq-akd-num nq-angka">
                                        {{ $p->nilai === null ? '—' : number_format((float) $p->nilai, 2, ',', '.') }}
                                        @if ($p->perlu_koreksi)<span title="Menunggu koreksi uraian" style="color:var(--on-warn)">✎</span>@endif
                                    </td>
                                    @if ($bolehAwasi && $aktif)
                                        <td style="white-space:nowrap; text-align:right">
                                            @if ($p->status === \App\Enums\StatusPeserta::Mengerjakan)
                                                <x-filament::link tag="button" wire:click="aturPeserta({{ $p->id }}, 'jeda')">Jeda</x-filament::link>
                                                <x-filament::link tag="button" wire:click="aturPeserta({{ $p->id }}, 'tambah_waktu', 10)" style="margin-left:.75rem">+10 mnt</x-filament::link>
                                            @elseif ($p->status === \App\Enums\StatusPeserta::Dijeda)
                                                <x-filament::link tag="button" wire:click="aturPeserta({{ $p->id }}, 'lanjut')">Lanjutkan</x-filament::link>
                                            @endif
                                            @if ($p->status !== \App\Enums\StatusPeserta::Selesai && $p->sesi_id)
                                                <x-filament::link tag="button" color="danger" style="margin-left:.75rem"
                                                    wire:click="aturPeserta({{ $p->id }}, 'reset')"
                                                    wire:confirm="Reset login {{ $p->santri?->nama }}? Peserta bisa masuk lagi dari perangkat lain; jawaban tetap tersimpan.">Reset login</x-filament::link>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($bolehKoreksi && $esai->isNotEmpty())
            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah"><strong>Koreksi jawaban uraian</strong><span class="nq-angka" style="color:var(--nuqth-ink-muted)">{{ $esai->count() }} menunggu</span></div>
                <div style="display:flex; flex-direction:column">
                    @foreach ($esai as $j)
                        <form wire:key="esai-{{ $j->id }}" wire:submit="simpanKoreksi({{ $j->id }})" style="padding:1rem; border-bottom:1px solid var(--nuqth-border); display:grid; gap:.5rem">
                            <div style="font-size:.8125rem; color:var(--nuqth-ink-muted)">{{ $namaPeserta[$j->ujian_peserta_id] ?? '' }}</div>
                            <div class="nq-soal-pratinjau" dir="{{ \App\Support\Akademik\TeksSoal::arah($j->soal?->pertanyaan) }}">{{ \App\Support\Akademik\TeksSoal::html($j->soal?->pertanyaan) }}</div>
                            <div dir="auto" style="white-space:pre-wrap; padding:.5rem .75rem; border-left:3px solid var(--nuqth-primary); background:var(--nuqth-surface)">{{ is_string($j->jawaban) && $j->jawaban !== '' ? $j->jawaban : '(tidak dijawab)' }}</div>
                            <div style="display:flex; gap:.5rem; align-items:center; flex-wrap:wrap">
                                <label style="display:flex; gap:.375rem; align-items:center">Skor
                                    <input type="text" inputmode="decimal" class="nq-akd-input-kecil" wire:model="koreksi.{{ $j->id }}.skor" required aria-label="Skor">
                                    <span class="nq-angka" style="color:var(--nuqth-ink-muted)">/ {{ $bobot[$j->soal_id] ?? 1 }}</span>
                                </label>
                                <input type="text" dir="auto" class="nq-akd-input-kecil" style="width:min(28rem,100%); text-align:left" wire:model="koreksi.{{ $j->id }}.umpan_balik" placeholder="Umpan balik (opsional)" maxlength="1000">
                                <x-filament::button type="submit" size="sm">Simpan koreksi</x-filament::button>
                            </div>
                        </form>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($analisis)
            <div class="nq-akd-lembar">
                <div class="nq-akd-bilah">
                    <strong>Analisis butir soal</strong>
                    <span style="color:var(--nuqth-ink-muted); font-size:.8125rem"><span class="nq-angka">{{ $analisis['peserta'] }}</span> peserta · {{ $ujian->analisis_pada?->translatedFormat('d M Y H.i') }}</span>
                </div>
                <div class="nq-akd-gulir">
                    <table class="nq-akd-tabel-biasa">
                        <thead>
                            <tr><th>Soal</th><th class="nq-akd-num">p</th><th>Kesukaran</th><th class="nq-akd-num">D</th><th>Daya beda</th><th>Pengecoh</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($analisis['butir'] as $soalId => $h)
                                @php $s = $soalAnalisis->get($soalId); @endphp
                                <tr>
                                    <td style="max-width:28rem" dir="{{ \App\Support\Akademik\TeksSoal::arah($s?->pertanyaan) }}">{{ \Illuminate\Support\Str::limit(strip_tags((string) \App\Support\Akademik\TeksSoal::html($s?->pertanyaan)), 90) }}</td>
                                    <td class="nq-akd-num nq-angka">{{ $h['p'] === null ? '—' : number_format($h['p'], 2, ',', '') }}<span class="nq-akd-meter" aria-hidden="true"><span style="width:{{ (int) round(($h['p'] ?? 0) * 100) }}%"></span></span></td>
                                    <td>{{ $labelKesukaran[$h['kesukaran']] ?? $h['kesukaran'] }}</td>
                                    <td class="nq-akd-num nq-angka">{{ $h['d'] === null ? '—' : number_format($h['d'], 2, ',', '') }}</td>
                                    <td>
                                        @if ($h['daya_beda'] === 'buruk')
                                            <x-nq.status jenis="danger">✗ Perlu revisi</x-nq.status>
                                        @elseif (in_array($h['daya_beda'], ['baik', 'sangat_baik'], true))
                                            <x-nq.status jenis="ok">✓ {{ $labelDayaBeda[$h['daya_beda']] }}</x-nq.status>
                                        @else
                                            {{ $labelDayaBeda[$h['daya_beda']] ?? '—' }}
                                        @endif
                                    </td>
                                    <td>
                                        @if ($h['pengecoh'] === [])
                                            <span style="color:var(--nuqth-ink-muted)">—</span>
                                        @else
                                            @php $berfungsi = collect($h['pengecoh'])->where('berfungsi', true)->count(); @endphp
                                            <span class="nq-angka">{{ $berfungsi }}/{{ count($h['pengecoh']) }}</span> berfungsi
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="nq-akd-bantuan">p = proporsi menjawab benar (sukar &lt; 0,30; mudah &gt; 0,70). D = selisih kelompok atas–bawah 27% (perlu revisi &lt; 0,20). Pengecoh berfungsi bila dipilih ≥ 5% peserta.</p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
