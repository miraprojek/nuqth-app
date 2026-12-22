{{-- Student Academic Report — End of Semester Assessment (English): Letter, Points (4.00), Semester GPA, legend. --}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    $tingkat = $b['kelas']['tingkat'];
@endphp
@include('dokumen.rapor-pondok._kop', ['bahasa' => 'en'])
<div class="judul">STUDENT ACADEMIC REPORT</div>
<div class="subjudul">End of Semester Assessment</div>
<table class="identitas">
    <tr>
        <td class="l">Student Name</td><td class="t">:</td><td><strong>{{ $b['santri']['nama'] }}</strong></td>
        <td class="l">Grade / Class</td><td class="t">:</td><td>Grade {{ $tingkat }} / {{ $b['kelas']['nama'] }}</td>
    </tr>
    <tr>
        <td class="l">Student ID / NISN</td><td class="t">:</td><td class="nq-angka">{{ $b['santri']['nis'] }} / {{ $b['santri']['nisn'] ?? '–' }}</td>
        <td class="l">Semester</td><td class="t">:</td><td>{{ $b['semester'] === 1 ? 'First Semester' : 'Second Semester' }}</td>
    </tr>
    <tr><td class="l">Academic Year</td><td class="t">:</td><td>{{ $b['tahun_ajaran'] }}</td><td></td><td></td><td></td></tr>
</table>
<table class="nilai">
    <thead>
    <tr><th style="width: 8mm">No</th><th>Subject</th><th style="width: 14mm">Pass Mark</th><th style="width: 14mm">Score</th><th style="width: 13mm">Letter</th><th style="width: 14mm">Points</th><th style="width: 28mm">Description</th></tr>
    </thead>
    <tbody>
    @foreach ($b['grup'] as $g)
        @if ($g['id'])
            <tr class="grup"><td colspan="7">{{ $g['kode'] }}. {{ $g['en'] }}</td></tr>
        @endif
        @foreach ($g['mapel'] as $m)
            <tr>
                <td class="n">{{ $m['no'] }}</td><td>{{ $m['nama_inggris'] ?: $m['nama'] }}</td><td class="n">{{ $m['kkm'] }}</td>
                <td class="n @if ($m['merah']) merah @endif">{{ $m['teks'] }}</td>
                <td class="n">{{ $m['predikat']['huruf'] ?? '–' }}</td>
                <td class="n">{{ $m['predikat'] ? number_format($m['predikat']['poin'], 2) : '–' }}</td>
                <td>{{ $m['predikat']['en'] ?? '–' }}</td>
            </tr>
        @endforeach
    @endforeach
    <tr class="rekap"><td colspan="3">Total Score</td><td class="n">{{ D::teks($b['jumlah']) }}</td><td colspan="3"></td></tr>
    <tr class="rekap"><td colspan="3">Average Score</td><td class="n">{{ D::teks($b['rata']) }}</td><td colspan="3">{{ $b['predikat_rata']['en'] ?? '' }}</td></tr>
    <tr class="rekap"><td colspan="3">Semester GPA (4.00 scale)</td><td class="n">{{ $b['ips'] === null ? '–' : number_format($b['ips'], 2) }}</td><td colspan="3"></td></tr>
    @if ($b['peringkat'])
        <tr class="rekap"><td colspan="3">Class Rank</td><td class="n">{{ $b['peringkat'] }} of {{ $b['jumlah_santri'] }}</td><td colspan="3"></td></tr>
    @endif
    </tbody>
</table>
<table class="kotak" style="margin-top: 2mm; font-size: 7.5pt">
    <tr><th>Score</th><th>Letter</th><th>Points</th><th>Description</th></tr>
    @foreach ($b['legenda'] as $l)
        <tr><td class="n">{{ D::teks($l['min']) }}–{{ D::teks(floor($l['maks'])) }}</td><td class="n">{{ $l['huruf'] }}</td><td class="n">{{ number_format($l['poin'], 2) }}</td><td>{{ $l['en'] }}</td></tr>
    @endforeach
</table>
<table class="dua">
    <tr>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2">Absences</th></tr>
                <tr><td>Sick</td><td style="width: 22mm">{{ $b['kehadiran']['sakit'] }} days</td></tr>
                <tr><td>Excused</td><td>{{ $b['kehadiran']['izin'] }} days</td></tr>
                <tr><td>Unexcused</td><td>{{ $b['kehadiran']['alpa'] }} days</td></tr>
            </table>
        </td>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2">Character</th></tr>
                @foreach ($b['kepribadian'] as $k)
                    <tr><td>{{ $k['en'] }}</td><td style="width: 32mm">{{ $k['nilai_en'] ?? '–' }}</td></tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
<div class="catatan"><div class="h">Homeroom Teacher's Remarks</div><div class="isi">{{ $b['catatan']['en'] }}</div></div>
@include('dokumen.rapor-pondok._ttd', ['bahasa' => 'en', 'qr' => $b['qr']['rapor']])
