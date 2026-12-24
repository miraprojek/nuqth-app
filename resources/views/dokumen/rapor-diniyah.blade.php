{{--
    Rapor diniyah berbahasa Arab (kanan→kiri), satu santri per halaman. dompdf tidak mendukung bidi, maka urutan kolom ditulis
    terbalik (kolom pertama secara logis ada di paling kanan) dan teks Arab dibentuk lewat ArabPdf (D-057).
--}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\ArabPdf;
    use App\Support\Format\AngkaId;
    use Illuminate\Support\HtmlString;
    $ar = fn (?string $t, int $maks = 0): HtmlString => new HtmlString('<span class="ar-kecil">'.ArabPdf::tampil($t, $maks).'</span>');
    $angka = fn (mixed $n): string => $pengaturan->angka_arab ? ArabPdf::angkaArab((string) $n) : (string) $n;
    // Arab dibentuk ArabPdf, Latin apa adanya.
    $bebas = fn (?string $t, int $maks): string|HtmlString => $t !== null && preg_match('/\p{Arabic}/u', $t) === 1 ? $ar($t, $maks) : (string) $t;
    $semesterAr = [1 => 'الفصل الدراسي الأول', 2 => 'الفصل الدراسي الثاني'];
@endphp
@section('judul-berkas', 'Rapor Diniyah')
@section('gaya')
<style>
    table.rtl-an td, table.kotak.rtl-an th { text-align: right; }
    table.rtl-an td.n { text-align: center; }
    table.nilai td.catatan { font-size: 7.4pt; line-height: 1.15; }
    table.identitas-ar { width: 100%; border-collapse: collapse; margin: 1mm 0 2mm; }
    table.identitas-ar td { text-align: right; padding: .3mm 1mm; vertical-align: middle; line-height: 1.1; }
    table.identitas-ar td.l { width: 26mm; color: #5A6863; }
    table.identitas-ar .ar-kecil { font-size: 11pt; line-height: .7; }
    .subjudul .ar-kecil { font-size: 12pt; line-height: .8; }
</style>
@endsection
@section('isi')
@foreach ($rapor as $r)
    @php($d = $r['data'])
    <div class="halaman arab {{ count($d['mapel']) + count($d['umum'] ?? []) > 11 ? 'padat' : '' }}">
        @if ($r['draf'])<div class="draf">DRAF</div>@endif
        @include('dokumen._kop-resmi', ['kop' => [...$kop, 'lembaga' => $d['unit']['nama'] ?? $kop['lembaga']]])
        <div class="judul-arab">{{ ArabPdf::tampil($pengaturan->judul_arab ?: 'كشف الدرجات') }}</div>
        <div class="subjudul">{{ $pengaturan->judul ?: 'Laporan Hasil Belajar Diniyah' }} · {{ $d['tahun_ajaran'] }}<br>{{ $ar($semesterAr[(int) $d['semester']] ?? '') }}</div>

        <table class="identitas-ar">
            <tr><td>{{ $d['kelas']['nama'] }}</td><td class="l">{{ $ar('الفصل') }}</td><td><strong>{{ $d['santri']['nama'] }}</strong></td><td class="l">{{ $ar('اسم الطالب') }}</td></tr>
            <tr><td>{{ $r['nomor'] ?? '–' }}</td><td class="l">{{ $ar('رقم الكشف') }}</td><td>{{ $d['santri']['nis'] }}</td><td class="l">{{ $ar('رقم القيد') }}</td></tr>
        </table>

        <table class="nilai rtl-an">
            <thead><tr>
                <th>{{ $ar('ملاحظة') }}</th><th style="width: 20mm">{{ $ar('التقدير') }}</th><th style="width: 16mm">{{ $ar('الدرجة') }}</th>
                <th style="width: 20mm">{{ $ar('الحد الأدنى') }}</th><th style="width: 46mm">{{ $ar('المادة') }}</th><th style="width: 10mm">{{ $ar('الرقم') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($d['mapel'] as $i => $m)
                <tr class="{{ $i % 2 ? 'zebra' : '' }}">
                    <td class="catatan">@if ($m['tuntas'] === true)<span class="tuntas">✓</span>@elseif ($m['tuntas'] === false)<span class="merah">✗</span>@endif {{ $bebas($m['deskripsi'], 40) }}</td>
                    <td class="n">{{ $ar($m['predikat_arab'] ?? $m['predikat_label'] ?? '–') }}</td>
                    <td class="n"><strong>{{ $m['nilai'] === null ? '–' : $angka(number_format((float) $m['nilai'], 0)) }}</strong></td>
                    <td class="n">{{ $angka($m['kkm']) }}</td>
                    <td>{{ $m['nama_arab'] ? $ar($m['nama_arab']) : $m['nama'] }}</td>
                    <td class="n">{{ $angka($i + 1) }}</td>
                </tr>
            @endforeach
            <tr class="rekap">
                <td colspan="2" class="n">{{ $d['rata'] === null ? '–' : $angka(number_format((float) $d['rata'], 2)) }}@if ($pengaturan->tampilkan_peringkat && $d['peringkat']) · {{ $angka($d['peringkat']) }}/{{ $angka($d['jumlah_santri']) }}@endif</td>
                <td class="n">{{ $angka(number_format((float) $d['jumlah'], 0)) }}</td>
                <td colspan="3">{{ $ar('المجموع / المعدل') }}</td>
            </tr>
            </tbody>
        </table>
        @include('dokumen._rapor-umum')

        <div class="utuh">
            <table class="dua"><tr>
                <td><table class="kotak rtl-an">
                    <tr><th colspan="2">{{ $ar('الغياب') }}</th></tr>
                    @foreach (['sakit' => 'مريض', 'izin' => 'بإذن', 'alpa' => 'بدون إذن'] as $kunci => $label)<tr><td class="n" style="width: 22mm">{{ $angka($d['kehadiran'][$kunci]) }}</td><td>{{ $ar($label) }}</td></tr>@endforeach
                </table></td>
                <td><table class="kotak rtl-an">
                    <tr><th colspan="2">{{ $ar('السلوك') }}</th></tr>
                    <tr><td>{{ $bebas($r['sikap'], 40) }}</td><td style="width: 28mm">{{ $ar($r['predikat_sikap']?->labelArab() ?? '–') }}</td></tr>
                </table></td>
            </tr></table>
            <table class="kotak rtl-an" style="margin-top: 2mm">
                <tr><th>{{ $ar('ملاحظات ولي الفصل') }}</th></tr>
                <tr><td class="tulis">{{ $r['catatan'] ? $bebas($r['catatan'], 80) : '–' }}</td></tr>
            </table>
            <x-pdf.ttd :kolom="[
                ['jabatan' => $ar('ولي الأمر')],
                ['atas' => $ar('مدير المعهد'), 'jabatan' => $pengaturan->jabatan_kepala ?: 'Mudir', 'nama' => $d['unit']['kepala'] ?? null],
                ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$tanggal, 'jabatan' => $ar('ولي الفصل'), 'nama' => $d['wali_kelas'] ?? null],
            ]" />
        </div>
    </div>
@endforeach
@endsection
