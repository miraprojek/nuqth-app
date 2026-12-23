@php
    use App\Enums\StatusSesiPotensi;
    $lencana = fn (StatusSesiPotensi $s): string => match ($s) { StatusSesiPotensi::Draft => 'netral', StatusSesiPotensi::Aktif => 'ok', StatusSesiPotensi::Ditutup => 'info' };
    $f = fn (float|int|null $n, int $d = 0): string => $n === null ? '–' : \App\Support\Format\AngkaId::nilai($n, $d);
    $tingkat = fn (?float $p): int => match (true) { $p === null || $p < 20 => 0, $p < 40 => 1, $p < 60 => 2, $p < 80 => 3, default => 4 };
@endphp
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
    @if ($s === null)
        <x-filament::section heading="Daftar sesi">
            @if ($daftar->isEmpty())
                <x-nq.empty-state ikon="kosong" judul="Belum ada sesi">Tekan Buat sesi, pilih instrumen dan kelas, lalu buka sesinya.</x-nq.empty-state>
            @else
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>Sesi</th><th>Instrumen</th><th>Diisi oleh</th><th>Periode</th><th>Status</th><th class="nq-akd-num">Hasil</th></tr></thead>
                    <tbody>
                        @foreach ($daftar as $x)
                            <tr wire:key="sesi-{{ $x->id }}">
                                <td><button type="button" class="nq-pot-tautan" wire:click="buka({{ $x->id }})">{{ $x->nama }}</button></td>
                                <td>{{ $x->instrumen->nama }}</td><td>{{ $x->responden->getLabel() }}</td>
                                <td>{{ $x->unit->kode }} · {{ $x->tahunAjaran->nama }} · {{ $x->semester->getLabel() }}</td>
                                <td><x-nq.status :jenis="$lencana($x->status)">{{ $x->status->getLabel() }}</x-nq.status></td><td class="nq-akd-num">{{ $x->hasil_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="nq-pot-kepala">
                <div>
                    <button type="button" class="nq-pot-tautan" wire:click="buka(null)">← Semua sesi</button>
                    <h2 class="text-lg font-bold">{{ $s->nama }}</h2>
                    <span class="nq-pot-redup">{{ $s->instrumen->nama }} · diisi {{ mb_strtolower($s->responden->getLabel()) }} · {{ $s->tahunAjaran->nama }} {{ $s->semester->getLabel() }}{{ $s->selesai ? ' · sampai '.$s->selesai->translatedFormat('j F Y H.i') : '' }}</span>
                </div>
                <x-nq.status :jenis="$lencana($s->status)">{{ $s->status->getLabel() }}</x-nq.status>
            </div>
            <div class="nq-pot-aksi" style="margin-top: 1rem" data-nq-tur="potensi-aksi">
                @foreach (['status', 'ubah', 'kertas', 'impor', 'hitung'] as $a)@if ($this->{$a.'Action'}->isVisible()) {{ $this->{$a.'Action'} }} @endif @endforeach
            </div>
        </x-filament::section>

        <x-filament::section>
            <div class="nq-akd-filter">
                <label class="nq-akd-label"><span>Kelas</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="kelas"><option value="">Semua kelas sesi ini</option>@foreach ($pilihanKelas as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <div class="nq-pot-tab" data-nq-tur="potensi-tab">
                    @foreach (\App\Filament\Pages\Pembinaan\SesiPotensi::TAB as $k => $l)<button type="button" wire:click="$set('tab', '{{ $k }}')" aria-pressed="{{ $tabAktif === $k ? 'true' : 'false' }}">{{ $l }}</button>@endforeach
                </div>
            </div>
            @if ($satu !== null && \App\Filament\Support\Aksi::bisa('potensi.cetak'))
                <div class="nq-pot-aksi" style="margin-top: 1rem" data-nq-tur="potensi-cetak">
                    @php($km = $s->instrumen->jenis_analisis === 'KM')
                    @if ($s->responden === \App\Enums\RespondenPotensi::Santri && $lihat)
                        @if ($this->kelas !== '' || count($pilihanKelas) === 1)
                            @foreach ([...($km ? ['rekap' => 'Rekap kelas (PDF)', 'konsep' => 'Sampul & lampiran'] : []), 'rekap-xlsx' => 'Excel', 'rekap-csv' => 'CSV'] as $jenis => $l)
                                <x-filament::button tag="a" size="sm" color="gray" :href="route('filament.admin.potensi.kelas', [$s->id, $satu, $jenis])" target="_blank">{{ $l }}</x-filament::button>
                            @endforeach
                            @if ($km && $this->kelas !== '') {{ $this->cetakAction }} @endif
                        @endif
                    @endif
                    @foreach (['angket' => 'Angket kertas', 'kartu' => 'Kartu akses'] as $jenis => $l)
                        <x-filament::button tag="a" size="sm" color="gray" :href="route('filament.admin.potensi.kelas', [$s->id, $satu, $jenis])" target="_blank">{{ $l }}</x-filament::button>
                    @endforeach
                </div>
                @foreach ($cetakan as $c)
                    <p class="nq-pot-redup" @if (! in_array($c->status->value, ['selesai', 'gagal'], true)) wire:poll.5s @endif>
                        Laporan sekelas {{ $c->created_at->translatedFormat('j F Y H.i') }}: {{ $c->status->getLabel() }}, {{ $c->jumlah }} laporan
                        @if ($c->status === \App\Enums\StatusCetak::Selesai)<a class="nq-pot-tautan" href="{{ route('filament.admin.potensi.massal', $c->id) }}" target="_blank">Unduh</a>@endif
                    </p>
                @endforeach
            @endif
        </x-filament::section>

        @if ($laporanImpor !== [])
            <x-filament::section heading="Laporan impor" collapsible>
                <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa"><thead><tr><th class="nq-akd-num">Baris</th><th>NIS</th><th>Status</th><th>Keterangan</th></tr></thead>
                    <tbody>@foreach ($laporanImpor as $b)<tr><td class="nq-akd-num">{{ $b['baris'] }}</td><td>{{ $b['nis'] }}</td><td><x-nq.status :jenis="['valid' => 'ok', 'dilewati' => 'info'][$b['status']] ?? 'danger'">{{ ucfirst($b['status']) }}</x-nq.status></td><td>{{ $b['pesan'] }}</td></tr>@endforeach</tbody></table></div>
            </x-filament::section>
        @endif

        @if ($tabAktif === 'monitor')
            @php($jml = collect($monitor)->countBy('status'))
            <x-filament::section heading="Monitor peserta" :description="($jml['SELESAI'] ?? 0).' selesai, '.($jml['PROSES'] ?? 0).' sedang mengisi, '.($jml['BELUM'] ?? 0).' belum mulai'">
                <div class="nq-akd-gulir" @if ($s->status === StatusSesiPotensi::Aktif) wire:poll.30s.visible @endif><table class="nq-akd-tabel-biasa">
                    <thead><tr><th>NIS</th><th>Nama</th><th>Status</th><th class="nq-akd-num">Progres</th><th class="nq-akd-num">Durasi</th><th>Waktu</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($monitor as $m)
                            <tr wire:key="m-{{ $m['santri']->id }}">
                                <td class="nq-angka">{{ $m['santri']->nis }}</td><td>{{ $m['santri']->nama }}</td>
                                <td>
                                    <x-nq.status :jenis="['SELESAI' => 'ok', 'PROSES' => 'info'][$m['status']] ?? 'netral'">{{ ['SELESAI' => 'Selesai', 'PROSES' => 'Sedang mengisi'][$m['status']] ?? 'Belum mulai' }}</x-nq.status>
                                    @if ($m['flag'] !== [])<x-nq.status jenis="warn">Tinjau</x-nq.status>@endif
                                </td>
                                <td class="nq-akd-num">{{ $m['progres'] }}%</td><td class="nq-akd-num">{{ $m['durasi'] === null ? '–' : intdiv($m['durasi'], 60).'m '.($m['durasi'] % 60).'d' }}</td>
                                <td>{{ $m['pada']?->translatedFormat('j M H.i') ?? '–' }}</td>
                                <td>@if ($m['lembar_id'] !== null){{ ($this->resetAction)(['lembar' => $m['lembar_id']]) }}@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="7">Tidak ada peserta pada kelas yang boleh Anda lihat.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </x-filament::section>
        @elseif (! $lihat)
            <x-filament::section><x-nq.empty-state ikon="kosong" judul="Skor hanya untuk BK">Hasil tes penalaran dibaca konselor, psikolog, dan pimpinan.</x-nq.empty-state></x-filament::section>
        @elseif ($rekap !== null)
            @if ($rekap['selesai'] === 0)
                <x-filament::section><x-nq.empty-state ikon="kosong" judul="Belum ada hasil">Rekap muncul setelah ada angket yang selesai.</x-nq.empty-state></x-filament::section>
            @else
                <x-filament::section heading="Heatmap skor" description="Angka = persen. Bergaris bawah = dominan. Makin gelap, makin tinggi.">
                    <div class="nq-akd-gulir"><table class="nq-pot-panas">
                        <thead><tr><th class="nq-pot-nama">Nama</th>@foreach ($rekap['dimensi'] as $x)<th>{{ $x['nama'] }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($rekap['siswa'] as $h)
                                <tr><th class="nq-pot-nama" scope="row"><a class="nq-pot-tautan" href="{{ \App\Filament\Pages\Pembinaan\HasilPotensi::tautan($h) }}">{{ $h->santri->nama }}</a></th>
                                    @foreach ($rekap['dimensi'] as $x)<td class="nq-pot-sel" data-t="{{ $tingkat($h->persen[$x['kode']] ?? null) }}" data-dominan="{{ in_array($x['kode'], $h->dominan, true) ? 1 : 0 }}">{{ $f($h->persen[$x['kode']] ?? null) }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </x-filament::section>
                <x-filament::section heading="Statistik per bidang">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Bidang</th><th class="nq-akd-num">Rata-rata</th><th class="nq-akd-num">Simpangan baku</th><th class="nq-akd-num">Dominan</th>@foreach (array_keys($rekap['dimensi'][0]['band']) as $b)<th class="nq-akd-num">{{ $b }}</th>@endforeach</tr></thead>
                        <tbody>@foreach ($rekap['dimensi'] as $x)<tr><td>{{ $x['nama'] }}</td><td class="nq-akd-num">{{ $f($x['rata'], 1) }}</td><td class="nq-akd-num">{{ $f($x['sb'], 1) }}</td><td class="nq-akd-num">{{ $x['dominan'] }}</td>@foreach ($x['band'] as $n)<td class="nq-akd-num">{{ $n }}</td>@endforeach</tr>@endforeach</tbody>
                    </table></div>
                </x-filament::section>
                <x-filament::section heading="Strategi mengajar yang disarankan" description="Dari tiga bidang dengan rata-rata tertinggi.">
                    <div class="nq-pot-narasi">@foreach ($rekap['teratas'] as $x)<p><strong>{{ $x['nama'] }} ({{ $f($x['rata'], 1) }}).</strong> {{ $x['strategi'] }}</p>@endforeach</div>
                </x-filament::section>
            @endif
        @elseif ($kualitas !== null)
            @php($alpha = str_starts_with($s->instrumen->skala, 'LIKERT') ? "Cronbach's Alpha" : 'KR-20')
            <x-filament::section :heading="'Kualitas instrumen ('.$alpha.')'" :description="'Dari '.$kualitas['n'].' lembar lengkap. Hasil baru cukup stabil bila respondennya minimal 30.'">
                @foreach ($kualitas['dimensi'] as $x)
                    <details class="nq-pot-kelompok" style="margin-bottom: .5rem">
                        <summary><strong>{{ $x['nama'] }}</strong> · {{ $alpha }} <span class="nq-angka">{{ $f($x['kr20'], 2) }}</span> · {{ $x['tafsir'] }}</summary>
                        <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                            <thead><tr><th>Butir</th><th>Pernyataan</th><th class="nq-akd-num">{{ $alpha === 'KR-20' ? 'p (benar/Ya)' : 'Rata-rata' }}</th><th class="nq-akd-num">Korelasi butir-sisa</th><th>Catatan</th></tr></thead>
                            <tbody>@foreach ($x['butir'] as $b)<tr><td class="nq-kode">{{ $b['kode'] }}</td><td>{{ $b['teks'] }}</td><td class="nq-akd-num">{{ $f($b['p'], 2) }}</td><td class="nq-akd-num">{{ $f($b['r'], 2) }}</td><td>{{ $b['catatan'] }}</td></tr>@endforeach</tbody>
                        </table></div>
                    </details>
                @endforeach
            </x-filament::section>
        @endif
    @endif
    </div>
</x-filament-panels::page>
