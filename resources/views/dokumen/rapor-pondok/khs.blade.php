{{-- Kartu Hasil Studi (KHS): nilai mentah + sumbangan per komponen, Nilai Akhir 2 desimal (merah < KKM), kotak rumus + contoh hitung (D-166). --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    use App\Support\Akademik\HitungKhs;
    use App\Support\Format\AngkaId;
    $K = $b['khs'];
    $bobot = $K['bobot'];
    $judul = ['ph' => 'Penilaian Harian & Tugas', 'nk' => 'Nilai Kehadiran', 'asts' => 'Asesmen Sumatif Tengah Semester', 'asas' => 'Asesmen Sumatif Akhir Semester'];
    // Bobot diatur sebagai bilangan bulat; hanya bobot hasil pembagian ulang (NK tidak dinilai) yang berdesimal.
    $pct = fn (int|float $v): string => AngkaId::persen((float) $v, floor($v) == $v ? 0 : 2);
    $contoh = $K['contoh'];
    $bagianGrup = D::halaman($b['grup']);
@endphp
@include('dokumen.rapor-pondok._kop')
<div class="judul">KARTU HASIL STUDI (KHS)</div>
<div class="subjudul">Rincian Penilaian Akhir Semester</div>
@include('dokumen.rapor-pondok._kepala-id')
@foreach ($bagianGrup as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div><div class="kecil">Lanjutan nilai: {{ $b['santri']['nama'] }} · {{ $b['kelas']['nama'] }}</div> @endif
    <table class="nilai khs">
        <thead>
        <tr>
            <th rowspan="2" style="width: 5mm">No</th><th rowspan="2">Mata Pelajaran</th><th rowspan="2" style="width: 6.5mm">KKM</th>
            @foreach (HitungKhs::KOLOM as $k)
                <th colspan="2">{{ HitungKhs::SINGKAT[$k] }}</th>
            @endforeach
            <th rowspan="2" style="width: 10mm">Nilai Akhir</th><th rowspan="2" class="nw" style="width: 12.5mm">Predikat</th><th rowspan="2" style="width: 9.5mm">Ket.</th>
        </tr>
        <tr>
            @foreach (HitungKhs::KOLOM as $k)
                <th style="width: 8.4mm">Nilai</th><th class="nw" style="width: 9.4mm">× {{ $pct($bobot[$k]) }}</th>
            @endforeach
        </tr>
        </thead>
        <tbody>
        @foreach ($grup as $g)
            @if ($g['id'])
                <tr class="grup"><td colspan="14">{{ $g['kode'] }}. {{ mb_strtoupper($g['id']) }}</td></tr>
            @endif
            @foreach ($g['mapel'] as $m)
                @php($n = $m['khs'])
                <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                    <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                    @foreach (HitungKhs::KOLOM as $k)
                        <td class="n">{{ D::teks($n['mentah'][$k] ?? null) }}</td>
                        <td class="n" style="color: #5A6863">{{ $n === null || ($k === 'nk' && ! $n['nk_dinilai']) ? '–' : D::teks($n['sumbangan'][$k]) }}</td>
                    @endforeach
                    <td class="n @if ($m['merah']) merah @endif"><b>{{ $m['teks'] }}</b></td>
                    <td class="n">{{ $m['predikat']['huruf'] ?? '–' }}</td>
                    <td class="n" style="font-size: 7.2pt">{{ $m['tuntas'] === null ? '–' : ($m['tuntas'] ? 'Tuntas' : 'Belum') }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($loop->last)
            <tr class="rekap">
                <td colspan="11">Rata-rata nilai akhir ({{ $K['dinilai'] }} dari {{ $K['jumlah_mapel'] }} mapel dinilai, {{ $b['tuntas'] }} tuntas)</td>
                <td class="n">{{ D::teks($b['rata']) }}</td><td class="n">{{ $b['predikat_rata']['huruf'] ?? '–' }}</td><td></td>
            </tr>
        @endif
        </tbody>
    </table>
@endforeach
<div class="utuh">
    <div class="rumus">
        <div class="h">Cara menghitung nilai akhir</div>
        <div class="besar">Nilai Akhir = @foreach (HitungKhs::KOLOM as $i => $k){{ $i ? ' + ' : '' }}({{ HitungKhs::SINGKAT[$k] }} × {{ $pct($bobot[$k]) }})@endforeach</div>
        <div class="ket">@foreach (HitungKhs::KOLOM as $i => $k){{ $i ? '; ' : '' }}<b>{{ HitungKhs::SINGKAT[$k] }}</b> = {{ $judul[$k] }}@endforeach.</div>
        @if ($contoh)
            @php($c = $contoh['khs'])
            <div class="contoh"><b>Contoh, {{ $contoh['nama'] }}:</b>
                @foreach (array_values(array_filter(HitungKhs::KOLOM, fn ($k) => $c['bobot'][$k] > 0)) as $i => $k){{ $i ? ' + ' : '' }}({{ D::teks($c['mentah'][$k] ?? 0.0) }} × {{ $pct($c['bobot'][$k]) }})@endforeach
                = <b>{{ D::teks($c['akhir']) }}</b>
            </div>
        @endif
        <div class="ket">Kolom "×" adalah sumbangan tiap komponen; nilai akhir adalah jumlahnya, dibulatkan 2 desimal. PH, ASTS, dan ASAS yang belum diisi dihitung 0. Bila belum ada catatan absensi,
            NK tidak dinilai dan bobotnya dibagi sebanding ke komponen lain. Nilai di bawah KKM dicetak merah dan ditandai "Belum".</div>
    </div>
    <table class="kotak" style="margin-top: 2mm">
        <tr><th>Ketidakhadiran semester ini</th><td class="n">Sakit: {{ $b['kehadiran']['sakit'] }} hari</td><td class="n">Izin: {{ $b['kehadiran']['izin'] }} hari</td><td class="n">Alpa: {{ $b['kehadiran']['alpa'] }} hari</td></tr>
    </table>
    <table class="kotak" style="margin-top: 1.5mm; font-size: 7.2pt">
        <tr><th>Skala predikat</th>@foreach ($b['legenda'] as $l)<td class="n"><b>{{ $l['huruf'] }}</b> {{ $l['id'] }}<br>{{ D::teks($l['min']) }}–{{ D::teks($l['maks']) }}</td>@endforeach</tr>
    </table>
    @include('dokumen.rapor-pondok._ttd', ['bahasa' => 'id', 'mudir' => false, 'qr' => $b['qr']['khs']])
</div>
