{{--
    I'dad Tadris (mapel kepesantrenan TMI), Tahap 12B D-141. dompdf tidak mengenal bidi: kolom label Arab diletakkan
    paling kanan (kolom pertama secara logis) dan teks Arab dibentuk lewat ArabPdf (D-057).
--}}
@php use App\Support\Dokumen\ArabPdf; @endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>I'dad Tadris — {{ $mapel->nama }} {{ $rencana->kelas->nama }}</title>
@include('dokumen._gaya-akademik')
<style>
    table.idad { width: 100%; border-collapse: collapse; }
    table.idad td { border: 1px solid #DDE5E1; padding: 1.5mm 2mm; vertical-align: top; }
    table.idad .ar { font-size: 13pt; line-height: 1.7; }
    table.idad td.bagian { width: 38mm; background: #F3F5F4; text-align: right; color: #0B5D4B; }
</style>
</head>
<body>
@include('dokumen._kop-akademik')
<h1>I'DAD TADRIS</h1>
<div class="sub ar">{!! ArabPdf::tampil('إعداد التدريس') !!}</div>
@include('dokumen._rencana-identitas')
<table class="idad" style="margin-top:4mm">
    <tr>
        <td>@include('dokumen._teks-campuran', ['teks' => $rencana->judul])</td>
        <td class="bagian"><span class="ar-kecil">{!! ArabPdf::tampil('الموضوع') !!}</span><div class="kecil">Topik</div></td>
    </tr>
    <tr>
        <td>@foreach ($rencana->butir as $b)@include('dokumen._teks-campuran', ['teks' => $b->materi])@endforeach</td>
        <td class="bagian"><span class="ar-kecil">{!! ArabPdf::tampil('المادة') !!}</span><div class="kecil">Butir silabus</div></td>
    </tr>
    @foreach ($rencana->jenis->bagian() as $kunci => [$label, $arab])
        @if (filled($rencana->isi[$kunci] ?? null))
            <tr>
                <td>@include('dokumen._teks-campuran', ['teks' => $rencana->isi[$kunci]])</td>
                <td class="bagian"><span class="ar-kecil">{!! ArabPdf::tampil($arab) !!}</span><div class="kecil">{{ $label }}</div></td>
            </tr>
        @endif
    @endforeach
</table>
@include('dokumen._rencana-ttd')
</body>
</html>
