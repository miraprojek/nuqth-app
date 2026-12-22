{{--
    كشف الدرجات — PAS versi Arab (kanan→kiri penuh). dompdf tanpa bidi: kolom ditulis terbalik (kolom logis pertama paling kanan),
    teks Arab dibentuk ArabPdf, angka Arab-Indik.
--}}
@php
    use App\Queries\Rapor\DataRaporPondok as D;
    use App\Support\Dokumen\ArabPdf;
    $ar = fn (?string $t, int $maks = 0) => ArabPdf::tampil($t, $maks);
    $n = fn (mixed $v): string => $v === null ? '–' : ArabPdf::angkaArab(str_replace('.', '٫', is_float($v) ? D::teks($v) : (string) $v));
    $smt = $b['semester'] === 1 ? 'الفصل الدراسي الأول' : 'الفصل الدراسي الثاني';
@endphp
@include('dokumen.rapor-pondok._kop', ['bismillah' => true, 'arabTebal' => true])
<div class="ar tengah" lang="ar" dir="rtl" style="font-weight: bold">{{ $ar('كشف الدرجات') }}</div>
<div class="ar-kecil tengah" lang="ar" dir="rtl">{{ $ar('نتائج اختبار نهاية الفصل الدراسي') }}</div>
<table class="identitas" dir="rtl" lang="ar">
    <tr>
        <td class="rtl">{{ $b['kelas']['nama'] }}</td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar('الصف') }}</td>
        <td class="rtl ar-kecil"><strong>{{ $b['santri']['nama_arab'] ? $ar($b['santri']['nama_arab']) : $b['santri']['nama'] }}</strong></td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar('اسم الطالب') }}</td>
    </tr>
    <tr>
        <td class="rtl ar-kecil">{{ $ar($smt) }}</td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar('الفصل الدراسي') }}</td>
        <td class="rtl ar-kecil">{{ $n($b['santri']['nis']) }} / {{ $n($b['santri']['nisn'] ?? '–') }}</td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar('رقم القيد') }}</td>
    </tr>
    <tr><td></td><td></td><td></td><td class="rtl ar-kecil">{{ $n($b['tahun_ajaran']) }}</td><td class="t ar-kecil">:</td><td class="l rtl ar-kecil">{{ $ar('العام الدراسي') }}</td></tr>
</table>
<table class="nilai" dir="rtl" lang="ar">
    <thead>
    <tr>
        <th class="ar-kecil" style="width: 32mm">{{ $ar('التقدير') }}</th>
        <th class="ar-kecil" style="width: 17mm">{{ $ar('الدرجة') }}</th>
        <th class="ar-kecil nw" style="width: 24mm">{{ $ar('الحد الأدنى') }}</th>
        <th class="ar-kecil">{{ $ar('المادة') }}</th>
        <th class="ar-kecil" style="width: 10mm">{{ $ar('الرقم') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($b['grup'] as $g)
        @if ($g['id'])
            <tr class="grup"><td colspan="5" class="rtl ar-kecil">{{ $ar($g['kode_ar'].'. '.($g['ar'] ?? $g['id'])) }}</td></tr>
        @endif
        @foreach ($g['mapel'] as $m)
            <tr>
                <td class="rtl ar-kecil">{{ $ar($m['predikat']['ar'] ?? '–') }}</td>
                <td class="n ar-kecil @if ($m['merah']) merah @endif">{{ $n($m['nilai']) }}</td>
                <td class="n ar-kecil">{{ $n($m['kkm']) }}</td>
                <td class="rtl ar-kecil">{{ $m['nama_arab'] ? $ar($m['nama_arab'], 40) : $m['nama'] }}</td>
                <td class="n ar-kecil">{{ $n($m['no']) }}</td>
            </tr>
        @endforeach
    @endforeach
    <tr class="rekap"><td></td><td class="n ar-kecil">{{ $n($b['jumlah']) }}</td><td colspan="3" class="rtl ar-kecil">{{ $ar('المجموع') }}</td></tr>
    <tr class="rekap"><td class="rtl ar-kecil">{{ $ar($b['predikat_rata']['ar'] ?? '') }}</td><td class="n ar-kecil">{{ $n($b['rata']) }}</td><td colspan="3" class="rtl ar-kecil">{{ $ar('المعدل') }}</td></tr>
    @if ($b['peringkat'])
        <tr class="rekap"><td></td><td class="n ar-kecil">{{ $n($b['peringkat']) }} {{ $ar('من') }} {{ $n($b['jumlah_santri']) }}</td><td colspan="3" class="rtl ar-kecil">{{ $ar('الترتيب') }}</td></tr>
    @endif
    </tbody>
</table>
<table class="dua" dir="rtl">
    <tr>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2" class="rtl ar-kecil">{{ $ar('السلوك') }}</th></tr>
                @foreach ($b['kepribadian'] as $k)
                    <tr><td class="rtl ar-kecil" style="width: 40%">{{ $k['nilai_ar'] ? $ar($k['nilai_ar']) : '–' }}</td><td class="rtl ar-kecil">{{ $ar($k['ar']) }}</td></tr>
                @endforeach
            </table>
        </td>
        <td>
            <table class="kotak" style="width: 100%">
                <tr><th colspan="2" class="rtl ar-kecil">{{ $ar('الغياب') }}</th></tr>
                <tr><td class="rtl ar-kecil" style="width: 40%">{{ $n($b['kehadiran']['sakit']) }} {{ $ar('أيام') }}</td><td class="rtl ar-kecil">{{ $ar('مرض') }}</td></tr>
                <tr><td class="rtl ar-kecil">{{ $n($b['kehadiran']['izin']) }} {{ $ar('أيام') }}</td><td class="rtl ar-kecil">{{ $ar('بإذن') }}</td></tr>
                <tr><td class="rtl ar-kecil">{{ $n($b['kehadiran']['alpa']) }} {{ $ar('أيام') }}</td><td class="rtl ar-kecil">{{ $ar('بدون عذر') }}</td></tr>
            </table>
        </td>
    </tr>
</table>
<div class="catatan" dir="rtl"><div class="h rtl ar-kecil" style="text-align: right">{{ $ar('ملاحظات مربي الفصل') }}</div>
    <div class="isi ar-kecil" style="text-align: right">{{ $b['catatan']['ar'] ? $ar($b['catatan']['ar'], 90) : '' }}</div></div>
<table class="ttd-rp" dir="rtl">
    <tr>
        <td><span class="ar-kecil">{{ $ar($b['tanggal']['ar']) }}</span><br><span class="ar-kecil">{{ $ar('مربي الفصل') }}</span><div class="ruang"></div>
            <span class="tebal-garis">{{ $b['wali_kelas']['nama'] ?? '...................................' }}</span><br>
            @if ($b['wali_kelas']['niy']) <span class="ar-kecil">{{ $ar('رقم التوظيف') }}:</span> {{ $b['wali_kelas']['niy'] }} @endif</td>
        <td><br><span class="ar-kecil">{{ $ar('ولي الأمر') }}</span><div class="ruang"></div><span class="tebal-garis">...................................</span></td>
    </tr>
    <tr><td style="vertical-align: bottom"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" bahasa="ar" lebar="86mm" /></td><td><span class="ar-kecil">{{ $ar('يعتمد،') }}</span><br><span class="ar-kecil">{{ $ar('مدير المعهد') }}</span><div class="ruang"></div>
        <span class="tebal-garis">{{ $b['mudir']['nama'] ?? '...................................' }}</span><br>
        @if ($b['mudir']['niy']) <span class="ar-kecil">{{ $ar('رقم التوظيف') }}:</span> {{ $b['mudir']['niy'] }} @endif</td></tr>
</table>
