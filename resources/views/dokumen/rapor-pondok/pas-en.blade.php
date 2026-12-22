{{-- Student Academic Report — End of Semester Assessment (English): Letter, Points (4.00), Semester GPA, legend. --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    $kelas = $b['kelas']['nama'];
    $bagianGrup = D::halaman($b['grup']);
@endphp
@include('dokumen.rapor-pondok._kop', ['bahasa' => 'en'])
<div class="judul">STUDENT ACADEMIC REPORT</div>
<div class="subjudul">End of Semester Assessment</div>
<x-pdf.identitas
    :kiri="[['Student Name', $b['santri']['nama']], ['Student ID / NISN', $b['santri']['nis'].' / '.($b['santri']['nisn'] ?: '–')], ['Homeroom Teacher', $b['wali_kelas']['nama']]]"
    :kanan="[['Grade / Class', 'Grade '.$kelas], ['Semester', $b['semester'] === 1 ? 'First Semester' : 'Second Semester'], ['Academic Year', $b['tahun_ajaran']]]" />
@foreach ($bagianGrup as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div><div class="kecil">Continued: {{ $b['santri']['nama'] }} · {{ $kelas }}</div> @endif
    <table class="nilai">
        <thead>
        <tr><th style="width: 7mm">No</th><th>Subject</th><th style="width: 18mm">Pass Mark</th><th style="width: 16mm">Score</th><th style="width: 14mm">Letter</th><th style="width: 15mm">Points</th><th style="width: 28mm">Description</th></tr>
        </thead>
        <tbody>
        @foreach ($grup as $g)
            @if ($g['id'])
                <tr class="grup"><td colspan="7">{{ $g['kode'] }}. {{ $g['en'] }}</td></tr>
            @endif
            @foreach ($g['mapel'] as $m)
                <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                    <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama_inggris'] ?: $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                    <td class="n @if ($m['merah']) merah @endif">{{ $m['teks'] }}</td>
                    <td class="n">{{ $m['predikat']['huruf'] ?? '–' }}</td>
                    <td class="n">{{ D::teks($m['predikat']['poin'] ?? null) }}</td>
                    <td class="n">{{ $m['predikat']['en'] ?? '–' }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($loop->last)
            <tr class="rekap"><td colspan="3">Total Score</td><td class="n">{{ D::teks($b['jumlah']) }}</td><td colspan="3">{{ $b['peringkat'] ? 'Class Rank: '.$b['peringkat'].' of '.$b['jumlah_santri'] : '' }}</td></tr>
            <tr class="rekap"><td colspan="3">Average Score</td><td class="n">{{ D::teks($b['rata']) }}</td><td class="n">{{ $b['predikat_rata']['huruf'] ?? '–' }}</td><td></td><td class="n">{{ $b['predikat_rata']['en'] ?? '' }}</td></tr>
            <tr class="rekap"><td colspan="3">Semester GPA (4.00 scale)</td><td class="n">{{ D::teks($b['ips']) }}</td><td colspan="3"></td></tr>
        @endif
        </tbody>
    </table>
@endforeach
<table class="kotak" style="margin-top: 2mm; font-size: 7.2pt">
    <tr><th>Score</th>@foreach ($b['legenda'] as $l)<td class="n">{{ D::teks($l['min']) }}–{{ D::teks($l['maks']) }}</td>@endforeach</tr>
    <tr><th>Letter (Points)</th>@foreach ($b['legenda'] as $l)<td class="n">{{ $l['huruf'] }} ({{ D::teks($l['poin']) }}) {{ $l['en'] }}</td>@endforeach</tr>
</table>
<table class="dua">
    <tr>
        <td>
            <table class="kotak">
                <tr><th colspan="3">Absences</th></tr>
                <tr><td class="n">Sick: {{ $b['kehadiran']['sakit'] }} days</td><td class="n">Excused: {{ $b['kehadiran']['izin'] }} days</td><td class="n">Unexcused: {{ $b['kehadiran']['alpa'] }} days</td></tr>
            </table>
            <table class="kotak" style="margin-top: 1.5mm">
                <tr><th>Homeroom Teacher's Remarks</th></tr>
                <tr><td class="tulis">{{ $b['catatan']['en'] }}</td></tr>
            </table>
        </td>
        <td>
            <table class="kotak">
                <tr><th colspan="4">Character</th></tr>
                @foreach (array_chunk($b['kepribadian'], 2) as $pasang)
                    <tr>@foreach ($pasang as $k)<td>{{ $k['en'] }}</td><td class="n">{{ $k['nilai_en'] ?? '–' }}</td>@endforeach</tr>
                @endforeach
            </table>
            <table class="kotak" style="margin-top: 1.5mm">
                <tr><th>Parent's Response</th></tr>
                <tr><td class="tulis"></td></tr>
            </table>
        </td>
    </tr>
</table>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'en', 'qr' => $b['qr']['rapor']])
