@php($persen = fn (?float $n): string => $n === null ? '–' : \App\Support\Format\AngkaId::persen($n, 0))
<x-filament-panels::page>
    <div class="nq nq-dasbor nq-akd">
        <x-filament::section>
            <div class="nq-akd-filter" data-nq-tur="potensi-saring">
                <label class="nq-akd-label"><span>Unit</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="unit"><option value="">Semua</option>@foreach ($units as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                <label class="nq-akd-label"><span>Kelas</span><x-filament::input.wrapper><x-filament::input.select wire:model.live="kelas"><option value="">Semua</option>@foreach ($pilihanKelas as $id => $nama)<option value="{{ $id }}">{{ $nama }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
            </div>
        </x-filament::section>

        @php($puncak = collect($d['dimensi'])->sortByDesc('dominan')->first())
        <section class="nq-kpi" data-nq-tur="potensi-kpi">
            @foreach ([
                [istilah('santri').' punya hasil', $d['santri'], $d['tahun'] ? 'Tahun ajaran '.$d['tahun'].', hasil terbaru per '.mb_strtolower(istilah('santri')) : 'Tahun ajaran aktif'],
                ['Dominan terbanyak', $d['santri'] === 0 ? '–' : $puncak['nama'], $d['santri'] === 0 ? 'Belum ada hasil' : $puncak['dominan'].' '.mb_strtolower(istilah('santri'))],
                ['Perlu ditinjau', $d['flag'], 'Jawaban seragam atau terlalu cepat'],
                ['Sesi sedang dibuka', $d['sesi_aktif'], 'Angket Kecerdasan Majemuk'],
            ] as [$label, $angka, $ket])
                <div class="nq-kpi-kartu"><span class="nq-kpi-label">{{ $label }}</span><strong class="nq-kpi-angka">{{ is_int($angka) ? number_format($angka, 0, ',', '.') : $angka }}</strong><span class="nq-kpi-ket">{{ $ket }}</span></div>
            @endforeach
        </section>

        @if ($d['santri'] === 0)
            <x-filament::section><x-nq.empty-state ikon="kosong" judul="Belum ada hasil tahun ini">Buat sesi di menu Sesi & Monitor, buka sesinya, lalu minta {{ mb_strtolower(istilah('santri')) }} mengisi di Portal.</x-nq.empty-state></x-filament::section>
        @else
            <div class="nq-an-grid" data-nq-tur="potensi-sebaran">
                <x-filament::section heading="Rata-rata per kecerdasan">
                    <ul class="nq-al-batang">@foreach ($d['dimensi'] as $x)<li><span title="{{ $x['nama'] }}">{{ $x['nama'] }}</span><i style="width: {{ $x['rata'] ?? 0 }}%"></i><b>{{ $persen($x['rata']) }}</b></li>@endforeach</ul>
                </x-filament::section>
                <x-filament::section heading="Sebaran kecerdasan dominan" description="Satu {{ mb_strtolower(istilah('santri')) }} bisa punya lebih dari satu.">
                    <ul class="nq-al-batang">@foreach ($d['dimensi'] as $x)<li><span title="{{ $x['nama'] }}">{{ $x['nama'] }}</span><i style="width: {{ round($x['dominan'] / $d['santri'] * 100) }}%"></i><b>{{ $x['dominan'] }}</b></li>@endforeach</ul>
                </x-filament::section>
                <x-filament::section heading="Putra dan putri">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Kecerdasan</th>@foreach ($d['jk'] as $label => $j)<th class="nq-akd-num">{{ $label }} ({{ $j['n'] }})</th>@endforeach</tr></thead>
                        <tbody>@foreach ($d['dimensi'] as $x)<tr><td>{{ $x['nama'] }}</td>@foreach ($d['jk'] as $j)<td class="nq-akd-num">{{ $persen($j['rata'][$x['kode']]) }}</td>@endforeach</tr>@endforeach</tbody>
                    </table></div>
                </x-filament::section>
                <x-filament::section heading="Progres pengisian per kelas">
                    <div class="nq-akd-gulir"><table class="nq-akd-tabel-biasa">
                        <thead><tr><th>Kelas</th><th>Sesi</th><th class="nq-akd-num">Selesai</th></tr></thead>
                        <tbody>@foreach ($d['progres'] as $p)<tr><td>{{ $p['kelas'] }}</td><td>{{ $p['sesi'] }}<x-nq.progres :nilai="$p['peserta'] === 0 ? 0 : $p['selesai'] / $p['peserta'] * 100" :label="'Progres '.$p['kelas']" /></td><td class="nq-akd-num">{{ $p['selesai'] }}/{{ $p['peserta'] }}</td></tr>@endforeach</tbody>
                    </table></div>
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
