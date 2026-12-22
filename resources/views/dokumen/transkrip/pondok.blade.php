{{-- Transkrip Pondok TMI tiga bahasa (Tahap 12D-2): 12 kolom Biasa / 6 kolom Intensif. Legenda, tanda tangan, dan QR selalu menempel pada baris nilai terakhir. --}}
@extends('dokumen._layout-dokumen')
@section('judul-berkas', 'Transkrip '.$t['santri']['nama'])
@section('kelas-body', 'padat')
@section('gaya') @include('dokumen.transkrip._gaya') @endsection
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    use App\Support\Dokumen\ArabPdf;
    use App\Support\Dokumen\NomorPegawai;
    $L = $t['lembaga'];
    $s = $t['santri'];
    $int = $t['program'] === 'intensif';
    $urutan = [1 => 'الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس'];
    $nihai = isset($t['bobot_rapor_nihai']);
    $praktik = $t['praktik'] ?? [];
    $rekap = $t['rekap'] ?? ['rata' => $t['rata'], 'akhir' => null, 'nihai' => null, 'huruf' => $t['predikat']['huruf'] ?? null];
    // Tabel maksimal 184 mm; dengan kolom Niha'i & nilai akhir, kolom semester dan nama mapel dipersempit.
    $lebar = $nihai ? ($int ? 13 : 7.7) : ($int ? 14 : 8.7);
    $ukur = $nihai ? [6, ...($int ? [37, 23.5] : [28.3, 16.4]), ...array_fill(0, count($t['kolom']) * 2, $lebar), ...array_fill(0, 4, $int ? 9.5 : 9.9)]
        : [6, ...($int ? [43, 29] : [31, 20.6]), ...array_fill(0, count($t['kolom']) * 2, $lebar), 11, 11];
    $kolom = count($t['kolom']) * 2;
    $id = [
        ['Nama', 'الاسم', 'Name', $s['nama'], $s['nama_arab']],
        ['NIS / NISN', 'رقم القيد', 'Student ID', $s['nis'].' / '.($s['nisn'] ?: '–'), null],
        ['Tempat, Tgl Lahir', 'مكان وتاريخ الميلاد', 'Place, Date of Birth', trim(($s['tempat_lahir'] ?? '').', '.($s['tanggal_lahir'] ?? ''), ', ').' / '.($s['tanggal_lahir_en'] ?? '–'), null],
        ['Jenis Kelamin', 'الجنس', 'Sex', $s['jk']['id'].' / '.$s['jk']['en'], $s['jk']['ar']],
        ['Program', 'البرنامج', 'Program', $int ? 'Intensif 3 tahun / Intensive' : 'Biasa 6 tahun / Regular', null],
        ['Tahun Masuk', 'سنة الالتحاق', 'Year of Entry', $s['tahun_masuk'] ?: '–', null],
        ['Tanggal Lulus', 'تاريخ التخرج', 'Date of Graduation', $t['tanggal_lulus'] ? \Illuminate\Support\Carbon::parse($t['tanggal_lulus'])->translatedFormat('j F Y') : '–', null],
    ];
    // Kepala tabel, catatan, dan seksi praktik memakan tempat: pecah lebih awal supaya halaman akhir tetap memuat nilai mapel.
    $halaman = D::halaman($t['grup'], match (true) { $praktik !== [] => max(4, 13 - count($praktik)), $nihai => 15, default => 22 });
@endphp
@section('isi')
<x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$L['nama']" :arab="$L['nama_arab']" :npsn="$L['npsn']" :alamat="$L['alamat']" :kontak="$L['kontak'] ?? ''" />
<div class="judul">TRANSKRIP NILAI AKADEMIK</div>
<div class="judul-arab" lang="ar" dir="rtl">{{ ArabPdf::tampil('كشف الدرجات الأكاديمية') }}</div>
<div class="subjudul"><i>Academic Transcript</i> · Nomor: <b>{{ $nomor }}</b></div>
<table class="tr-id tr-ar">
    @foreach ($id as $i => $r)
        <tr>
            <td class="l">{{ $r[0] }} {{ ArabPdf::tampil($r[1]) }} <i>{{ $r[2] }}</i></td><td class="t">:</td>
            <td>@if ($i === 0)<b>{{ $r[3] }}</b>@else{{ $r[3] }}@endif @if ($r[4]) &nbsp;{{ ArabPdf::tampil($r[4]) }}@endif</td>
            @if ($i === 0) <td class="f" rowspan="{{ count($id) }}"><x-pdf.pas-foto :src="$foto" /></td> @endif
        </tr>
    @endforeach
</table>
@foreach ($halaman as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div><div class="kecil">Lanjutan transkrip {{ $nomor }} · {{ $s['nama'] }}</div> @endif
    <table class="nilai tr">
        <thead>
        {{-- Baris ukur: DomPDF mengambil lebar kolom dari baris pertama, sedangkan kepala tabel memakai colspan. --}}
        <tr class="ukur">@foreach ($ukur as $mm)<th style="width: {{ $mm }}mm"></th>@endforeach</tr>
        <tr>
            <th rowspan="2">No</th>
            <th rowspan="2" colspan="2">Mata Pelajaran {{ ArabPdf::tampil('المادة') }} <span class="en">Subject</span></th>
            @foreach ($t['kolom'] as $i => $k)
                <th colspan="2">{{ $int ? $k.' Int' : 'Kelas '.$k }}<br>{{ ArabPdf::tampil($urutan[$int ? $i + 1 : $k]) }}<br><span class="en">Grade {{ $k }}</span></th>
            @endforeach
            <th rowspan="2">Rerata<br>{{ ArabPdf::tampil('المعدل') }}<br><span class="en">Average</span></th>
            @if ($nihai)
                <th rowspan="2">Ujian Niha'i<br>{{ ArabPdf::tampil('الامتحان النهائي', 8) }}<br><span class="en">Final Exam</span></th>
                <th rowspan="2">Nilai Akhir<br>{{ ArabPdf::tampil('الدرجة النهائية', 8) }}<br><span class="en">Final Score</span></th>
            @endif
            <th rowspan="2">Pred.<br>{{ ArabPdf::tampil('التقدير') }}<br><span class="en">Grade</span></th>
        </tr>
        <tr>@foreach ($t['kolom'] as $k)<th>I</th><th>II</th>@endforeach</tr>
        </thead>
        <tbody>
        @foreach ($grup as $g)
            @if ($g['id'])
                <tr class="grup"><td colspan="{{ count($ukur) }}">{{ $g['kode'] }}. {{ mb_strtoupper($g['id']) }} @if ($g['ar']) {{ ArabPdf::tampil($g['ar']) }} @endif <span class="en">{{ $g['en'] }}</span></td></tr>
            @endif
            @foreach ($g['mapel'] as $m)
                <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                    <td class="n">{{ $m['no'] }}</td>
                    <td class="nm">{{ $m['nama'] }}<br><span class="en">{{ $m['nama_inggris'] }}</span></td>
                    <td class="nr">{{ ArabPdf::tampil($m['nama_arab'], $int ? 22 : ($nihai ? 11 : 16)) }}</td>
                    @for ($i = 1; $i <= $kolom; $i++)<td class="n">{{ isset($m['nilai'][$i]) ? D::teks($m['nilai'][$i]) : '–' }}</td>@endfor
                    <td class="n">@if ($nihai){{ D::teks($m['rata']) }}@else<b>{{ D::teks($m['rata']) }}</b>@endif</td>
                    @if ($nihai)<td class="n">{{ D::teks($m['nihai']) }}</td><td class="n"><b>{{ D::teks($m['akhir']) }}</b></td>@endif
                    <td class="n">{{ $m['huruf'] ?? '–' }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($loop->last)
            <tr class="rekap">
                <td colspan="3">Rata-rata Semester {{ ArabPdf::tampil('معدل الفصل') }} <span class="en">Semester Average</span></td>
                @for ($i = 1; $i <= $kolom; $i++)<td class="n">{{ isset($t['rata_semester'][$i]) ? D::teks($t['rata_semester'][$i]) : '–' }}</td>@endfor
                <td class="n">{{ D::teks($rekap['rata']) }}</td>
                @if ($nihai)<td class="n">{{ D::teks($rekap['nihai']) }}</td><td class="n">{{ D::teks($rekap['akhir']) }}</td>@endif
                <td class="n">{{ $rekap['huruf'] ?? '–' }}</td>
            </tr>
        @endif
        </tbody>
    </table>
@endforeach
<div class="utuh tr-ar">
    @if ($praktik !== [])
        <div class="bar padat">UJIAN PRAKTIK / {{ ArabPdf::tampil('الامتحان العملي') }} / PRACTICAL EXAMINATIONS</div>
        <table class="nilai tr">
            <thead><tr>
                <th style="width: 6mm">No</th><th style="width: 54mm">Komponen <span class="en">Component</span></th><th style="width: 48mm">{{ ArabPdf::tampil('المادة') }}</th>
                <th style="width: 14mm">KKM</th><th style="width: 16mm">Nilai <span class="en">Score</span></th><th style="width: 40mm">Predikat {{ ArabPdf::tampil('التقدير') }} <span class="en">Grade</span></th>
            </tr></thead>
            <tbody>
            @foreach ($praktik as $p)
                <tr @if ($loop->even) class="zebra" @endif>
                    <td class="n">{{ $loop->iteration }}</td>
                    <td class="nm">{{ $p['nama_id'] }}{{ $p['masuk_kumulatif'] ? '' : ' *' }} <span class="en">{{ $p['nama_en'] }}</span></td>
                    <td class="nr">{{ ArabPdf::tampil($p['nama_ar'], 32) }}</td>
                    <td class="n">{{ $p['kkm'] }}</td><td class="n"><b>{{ D::teks($p['nilai']) }}</b></td>
                    <td>@if ($p['predikat'])<b>{{ $p['predikat']['huruf'] }}</b> · {{ $p['predikat']['id'] }} {{ ArabPdf::tampil($p['predikat']['ar']) }} <span class="en">{{ $p['predikat']['en'] }}</span>@else – @endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
    <table class="kotak" style="margin-top: 1.5mm">
        <tr>
            <th>Rata-rata Kumulatif {{ ArabPdf::tampil('المعدل التراكمي') }}</th><td class="n"><b>{{ D::teks($t['rata']) }}</b></td>
            <th>Predikat {{ ArabPdf::tampil('التقدير العام') }}</th><td class="n"><b>{{ $t['predikat']['huruf'] ?? '–' }}</b> · {{ $t['predikat']['id'] ?? '–' }} {{ ArabPdf::tampil($t['predikat']['ar'] ?? '') }}</td>
            <th>IPK / GPA (4,00)</th><td class="n"><b>{{ D::teks($t['ipk']) }}</b></td>
        </tr>
    </table>
    <table class="kotak" style="margin-top: 1mm; font-size: 6.8pt">
        <tr><th>Skala / Scale</th>@foreach ($t['legenda'] as $l)<td class="n">{{ $l['huruf'] }} ({{ D::teks($l['poin']) }}) · {{ D::teks($l['min']) }}–{{ D::teks($l['maks']) }}</td>@endforeach</tr>
        <tr><th>Predikat / Grade</th>@foreach ($t['legenda'] as $l)<td class="n">{{ $l['id'] }} · {{ $l['en'] }} {{ ArabPdf::tampil($l['ar']) }}</td>@endforeach</tr>
    </table>
    <div class="kecil" style="margin-top: .8mm">Transkrip memuat {{ $t['semester_terisi'] }} dari {{ $t['semester_maks'] }} semester. Tanda "–" berarti nilai belum ada dan tidak ikut rata-rata.@if ($nihai) Nilai akhir = {{ $t['bobot_rapor_nihai'] }}% rerata rapor + {{ 100 - $t['bobot_rapor_nihai'] }}% Niha'i; mapel tanpa Niha'i = rerata rapor.@endif @if (in_array(false, array_column($praktik, 'masuk_kumulatif'), true)) * = di luar kumulatif.@endif <i>This transcript covers {{ $t['semester_terisi'] }} of {{ $t['semester_maks'] }} semesters.</i></div>
    <x-pdf.ttd :qr="$qr" :kolom="[
        ['jabatan' => 'Pemilik Transkrip', 'nama' => $s['nama']],
        ['atas' => $tanggal, 'jabatan' => $L['jabatan'], 'nama' => $L['mudir']['nama'], 'nomor' => NomorPegawai::label($L['mudir']['niy'])],
    ]" />
</div>
@endsection
