@php $f = fn (?float $n): string => $n === null ? '—' : number_format($n, 1, ',', '.'); @endphp
<x-filament-panels::page>
    <div class="nq-akd nq-uj">
        <p class="nq-uj-catatan">Bobot: tulis <span class="nq-angka">{{ $bobot['tulis'] }}</span> · lisan <span class="nq-angka">{{ $bobot['lisan'] }}</span> · CBT <span class="nq-angka">{{ $bobot['cbt'] }}</span>
            — hanya moda yang diujikan pada mapel itu yang dihitung (bobot dinormalkan).</p>
        @forelse ($mapel as $m)
            @php $lengkap = collect($m['baris'])->whereNotNull('gabungan')->count(); $kirim = collect($m['baris'])->where('terkirim', true)->count(); @endphp
            <details class="nq-akd-lembar" wire:key="mk-{{ $m['mapel_kelas_id'] }}" data-nq-tur="ujian-gabungan">
                <summary class="nq-akd-bilah"><strong>{{ $m['mapel'] }} · {{ $m['kelas'] }}</strong>
                    <span class="nq-ringkas-ket">{{ collect($m['moda'])->map(fn ($x) => \App\Queries\Ujian\GabunganNilai::MODA[$x])->implode(' + ') }}</span>
                    @if ($kirim === count($m['baris']) && $kirim > 0)<x-nq.status jenis="ok">Terkirim</x-nq.status>
                    @else<x-nq.status :jenis="$lengkap === count($m['baris']) ? 'info' : 'warn'"><span class="nq-angka">{{ $lengkap }}/{{ count($m['baris']) }}</span> lengkap</x-nq.status>@endif
                </summary>
                @foreach ($m['catatan'] as $c)<p class="nq-uj-catatan"><x-nq.status jenis="warn">{{ $c }}</x-nq.status></p>@endforeach
                <div class="nq-akd-gulir" role="region" aria-label="Nilai {{ $m['mapel'] }} {{ $m['kelas'] }}" tabindex="0">
                    <table class="nq-uj-tabel">
                        <thead><tr><th scope="col">Santri</th>@foreach ($m['moda'] as $x)<th scope="col" class="nq-angka">{{ \App\Queries\Ujian\GabunganNilai::MODA[$x] }}</th>@endforeach<th scope="col" class="nq-angka">Gabungan</th></tr></thead>
                        <tbody>
                            @foreach ($m['baris'] as $b)
                                <tr><td>{{ $b['nama'] }}</td>@foreach ($m['moda'] as $x)<td class="nq-angka">{{ $f($b[$x]) }}</td>@endforeach
                                    <td class="nq-angka">@if ($b['gabungan'] === null)<x-nq.status jenis="warn">Belum lengkap</x-nq.status>@else<strong>{{ $f($b['gabungan']) }}</strong>@endif</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <x-nq.empty-state ikon="kosong" judul="Belum ada nilai ujian">Nilai muncul setelah jadwal tulis, majelis lisan, atau CBT event ini berjalan.</x-nq.empty-state>
        @endforelse
    </div>
</x-filament-panels::page>
