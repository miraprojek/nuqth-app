{{--
    كشف الدرجات — PAS versi Arab (kanan→kiri penuh). dompdf tanpa bidi: kolom ditulis terbalik (kolom logis pertama paling kanan),
    teks Arab dibentuk ArabPdf, angka Arab-Indik, teks Latin/kode diisolasi sebagai LTR.
--}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    use App\Support\Dokumen\ArabPdf;
    use App\Support\Dokumen\NomorPegawai;
    use Illuminate\Support\HtmlString;
    $ltr = fn (?string $t) => new HtmlString('<span class="latin" dir="ltr" style="unicode-bidi: isolate; font-size: 8.5pt;">'.e($t ?: '–').'</span>');
    $ar = fn (?string $t, int $maks = 0) => filled($t) ? ArabPdf::tampil($t, $maks) : $ltr(null);
    $n = fn (mixed $v) => $v === null ? $ltr(null) : ArabPdf::angkaArab(strtr(is_float($v) ? D::teks($v) : (string) $v, is_float($v) ? ['.' => '٬', ',' => '٫'] : []));
    $smt = $b['semester'] === 1 ? 'الفصل الدراسي الأول' : 'الفصل الدراسي الثاني';
    $bagianGrup = D::halaman($b['grup']);
    $S = $b['santri'];
@endphp
@include('dokumen.rapor-pondok._kop', ['bismillah' => true])
<div class="judul-arab" lang="ar" dir="rtl">{{ $ar('كشف الدرجات') }}</div>
<div class="tengah ar-strip" lang="ar" dir="rtl">{{ $ar('نتائج اختبار نهاية الفصل الدراسي') }}</div>
<table class="identitas" dir="rtl" lang="ar">
    @foreach ([
        [['الصف', $ltr($b['kelas']['nama'])], ['اسم الطالب', $S['nama_arab'] ? $ar($S['nama_arab']) : $ltr($S['nama'])]],
        [['الفصل الدراسي', $ar($smt)], ['رقم القيد', $n($S['nis'].' / '.($S['nisn'] ?: '–'))]],
        [['العام الدراسي', $n($b['tahun_ajaran'])], ['مربي الفصل', $ltr($b['wali_kelas']['nama'])]],
    ] as [$ki, $ka])
        <tr>
            <td class="v2 rtl ar-kecil">{{ $ki[1] }}</td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar($ki[0]) }}</td>
            <td class="v rtl ar-kecil">{{ $ka[1] }}</td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar($ka[0]) }}</td>
        </tr>
    @endforeach
</table>
@foreach ($bagianGrup as $h => $grup)
    @if ($h > 0) <div style="page-break-before: always"></div> @endif
    <table class="nilai" dir="rtl" lang="ar">
        <thead>
        <tr>
            <th class="ar-kecil" style="width: 34mm">{{ $ar('التقدير') }}</th>
            <th class="ar-kecil" style="width: 20mm">{{ $ar('الدرجة') }}</th>
            <th class="ar-kecil nw" style="width: 26mm">{{ $ar('الحد الأدنى') }}</th>
            <th class="ar-kecil">{{ $ar('المادة') }}</th>
            <th class="ar-kecil" style="width: 12mm">{{ $ar('الرقم') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($grup as $g)
            @if ($g['id'])
                <tr class="grup"><td colspan="5" class="rtl ar-kecil">@if ($g['ar']){{ $ar($g['kode_ar'].'. '.$g['ar']) }}@else{{ $ltr($g['id']) }} {{ $ar($g['kode_ar'].'.') }}@endif</td></tr>
            @endif
            @foreach ($g['mapel'] as $m)
                <tr @if ($m['no'] % 2 === 0) class="zebra" @endif>
                    <td class="n ar-kecil">{{ $ar($m['predikat']['ar'] ?? null) }}</td>
                    <td class="n ar-kecil @if ($m['merah']) merah @endif">{{ $n($m['nilai']) }}</td>
                    <td class="n ar-kecil">{{ $n($m['kkm']) }}</td>
                    <td class="rtl ar-kecil">{{ $m['nama_arab'] ? $ar($m['nama_arab'], 48) : $ltr($m['nama']) }}</td>
                    <td class="n ar-kecil">{{ $n($m['no']) }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($loop->last)
            <tr class="rekap"><td class="n ar-kecil">@if ($b['peringkat']){{ $n($b['jumlah_santri']) }} {{ $ar('من') }} {{ $n($b['peringkat']) }} {{ $ar('الترتيب:') }}@endif</td><td class="n ar-kecil">{{ $n($b['jumlah'] === null ? null : (float) $b['jumlah']) }}</td><td colspan="3" class="rtl ar-kecil">{{ $ar('المجموع') }}</td></tr>
            <tr class="rekap"><td class="n ar-kecil">{{ $ar($b['predikat_rata']['ar'] ?? null) }}</td><td class="n ar-kecil">{{ $n($b['rata'] === null ? null : (float) $b['rata']) }}</td><td colspan="3" class="rtl ar-kecil">{{ $ar('المعدل') }}</td></tr>
        @endif
        </tbody>
    </table>
@endforeach
<table class="dua" dir="rtl">
    <tr>
        <td>
            <table class="kotak">
                <tr><th colspan="4" class="rtl ar-kecil">{{ $ar('السلوك') }}</th></tr>
                @foreach (array_chunk($b['kepribadian'], 2) as $pasang)
                    <tr>@foreach (array_reverse($pasang) as $k)<td class="n ar-kecil">{{ $ar($k['nilai_ar']) }}</td><td class="rtl ar-kecil">{{ $ar($k['ar']) }}</td>@endforeach</tr>
                @endforeach
            </table>
        </td>
        <td>
            <table class="kotak">
                <tr><th colspan="3" class="rtl ar-kecil">{{ $ar('الغياب') }}</th></tr>
                <tr>@foreach (['alpa' => 'بدون عذر', 'izin' => 'بإذن', 'sakit' => 'مرض'] as $j => $teks)<td class="n ar-kecil">{{ $ar($teks) }}</td>@endforeach</tr>
                <tr>@foreach (['alpa', 'izin', 'sakit'] as $j)<td class="n ar-kecil">{{ $ar('أيام') }} {{ $n($b['kehadiran'][$j]) }}</td>@endforeach</tr>
            </table>
        </td>
    </tr>
</table>
<table class="kotak" style="margin-top: 1.5mm" dir="rtl">
    <tr><th class="rtl ar-kecil">{{ $ar('ملاحظات مربي الفصل') }}</th></tr>
    <tr><td class="tulis rtl ar-kecil">{{ $b['catatan']['ar'] ? $ar($b['catatan']['ar'], 90) : '' }}</td></tr>
</table>
<x-pdf.ttd bahasa="ar" :qr="$b['qr']['rapor']" :kolom="[
    ['atas' => $ar($b['tanggal']['ar']), 'jabatan' => $ar('مربي الفصل'), 'nama' => $b['wali_kelas']['nama'], 'nomor' => NomorPegawai::label($b['wali_kelas']['niy'])],
    ['atas' => $ar('يعتمد،'), 'jabatan' => $ar('مدير المعهد'), 'nama' => $b['mudir']['nama'], 'nomor' => NomorPegawai::label($b['mudir']['niy'])],
    ['jabatan' => $ar('ولي الأمر')],
]" />
