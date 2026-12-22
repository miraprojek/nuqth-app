{{-- Ijazah Pondok A4 potret satu halaman (Tahap 12D-2). Latar ornamen lembaga menggantikan bingkai resmi; semua blok berposisi mutlak dalam mm. --}}
@php
    use App\Support\Dokumen\ArabPdf;
    $ar = fn (?string $t): \Illuminate\Support\HtmlString => ArabPdf::tampil($t);
    $r = $i['redaksi'];
@endphp
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>Ijazah</title>
    <style>
        @font-face { font-family: "Arab Dokumen"; font-weight: normal; src: url("{{ $fontArab['regular'] }}") format("truetype"); }
        @font-face { font-family: "Arab Dokumen"; font-weight: bold; src: url("{{ $fontArab['bold'] }}") format("truetype"); }
        @font-face { font-family: "JetBrains Mono"; font-weight: normal; src: url("{{ str_replace('\\', '/', resource_path('fonts/JetBrainsMono-Regular.ttf')) }}") format("truetype"); }
        @page { margin: 0; }
        body { margin: 0; font-family: "Arab Dokumen", "DejaVu Sans"; font-size: 16pt; line-height: 1; color: #161A19; }
        .latar { position: absolute; top: 0; left: 0; width: 210mm; height: 296.8mm; }
        .b { position: absolute; left: 24mm; width: 162mm; text-align: center; line-height: .8; white-space: nowrap; }
        .latin { font-family: "Times-Roman", serif; font-weight: bold; line-height: 1; }
        .kn { text-align: right; }
        .kolom { position: absolute; line-height: .8; white-space: nowrap; text-align: right; }
        .foto { position: absolute; left: 91.5mm; top: 189mm; width: 27mm; height: 36mm; border: .5pt solid #161A19; }
        .contoh { position: absolute; top: 118mm; left: 20mm; width: 170mm; text-align: center; font-family: "DejaVu Sans"; font-weight: bold; font-size: 82pt; color: #B91C1C; opacity: .13; }
        .aman { position: absolute; border: .6pt dashed #B91C1C; }
        .qr { position: absolute; left: 141mm; top: 255mm; width: 36mm; text-align: center; }
        .qr-kode { font-family: "JetBrains Mono"; font-size: 5pt; line-height: 1; white-space: nowrap; }
    </style>
</head>
<body>
<img class="latar" src="{{ $ornamen }}" alt="">
@if ($i['nomor_sk'])<div class="b latin" style="top: 21mm; left: 31mm; width: 150mm; text-align: left; font-size: 10.5pt">Nomor SK: {{ $i['nomor_sk'] }}</div>@endif
<div class="b" style="top: 27mm; font-size: 21pt">{{ $ar('بِسْمِ اللهِ الرَّحْمٰنِ الرَّحِيْمِ') }}</div>
<div class="b" style="top: 38mm; font-size: 17pt; font-weight: bold">{{ $ar($i['program_arab']) }}</div>
<div class="b" style="top: 45.3mm; font-size: 24pt; font-weight: bold; color: #0B5D4B">{{ $ar($i['pondok_arab']) }}</div>
@if ($i['lokasi_arab'])<div class="b" style="top: 57.4mm; font-size: 12pt">{{ $ar($i['lokasi_arab']) }}</div>@endif
<div class="b latin" style="top: 65mm; font-size: 11pt">{{ $i['program_latin'] }}</div>
<div class="b latin" style="top: 69.6mm; font-size: 13pt">{{ $i['pondok_latin'] }}</div>
@if ($i['nspp'])<div class="b latin" style="top: 75mm; font-size: 11pt">NSPP : {{ $i['nspp'] }}</div>@endif
<div class="b latin" style="top: 79.6mm; font-size: 10pt">{{ $i['lokasi_latin'] }}</div>
<div class="b" style="top: 84.4mm; font-size: 40pt; font-weight: bold">{{ $ar('الشَّهَادَةُ') }}</div>

@foreach ([[107, $r['penerima'], $i['nama'].' '.$r['anak'].' '.$i['nama_ayah'], true], [117, 'دفتر القيد', $i['qaid'], false], [127, $r['lahir'], $i['lahir'], false]] as [$y, $label, $nilai, $tebal])
    <div class="kolom" style="top: {{ $y }}mm; left: 142mm; width: 40mm">{{ $ar($label) }}</div>
    <div class="kolom latin" style="top: {{ $y + 2 }}mm; left: 137mm; width: 4mm; text-align: center">:</div>
    <div class="kolom" style="top: {{ $tebal ? $y - .8 : $y }}mm; left: 26mm; width: 109mm; {{ $tebal ? 'font-weight: bold; font-size: 18pt' : '' }}">{{ $ar($nilai) }}</div>
@endforeach

<div class="b kn" style="top: 138mm; width: 158mm; font-size: 15.5pt">{{ $ar($r['lulus']) }}</div>
<div class="b kn" style="top: 147.5mm; width: 158mm">{{ $ar("الشهادة السنة  {$i['tahun_hijriah']}  هجرية \\ سنة  {$i['tahun_masehi']}  ميلادية") }}</div>
<div class="kolom" style="top: 157mm; left: 112mm; width: 70mm">{{ $ar("مجموعة النتائج : {$i['hasil']}") }}</div>
<div class="kolom" style="top: 157mm; left: 32mm; width: 70mm">{{ $ar("بتقدير عام : {$i['predikat']}") }}</div>
<div class="b kn" style="top: 166.5mm; width: 158mm">{{ $ar($r['hak']) }}</div>
<div class="b kn" style="top: 176mm; width: 158mm">{{ $ar("تحرير ب{$i['kota']} في {$i['tanggal']}") }}</div>

<div class="kolom" style="top: 189mm; left: 126mm; width: 52mm; text-align: center">{{ $ar('مدير المعهد') }}</div>
<div class="kolom" style="top: 189mm; left: 32mm; width: 52mm; text-align: center">{{ $ar('مدير المدرسة') }}</div>
@if ($foto)
    <img class="foto" src="{{ $foto }}" alt="">
@else
    <div class="foto"></div>
@endif
<div class="b" style="top: 226.5mm; font-size: 12pt">{{ $ar($r['foto']) }}</div>
@foreach ([[122, $i['direktur']], [28, $i['kepala']]] as [$x, $nama])
    <div class="kolom" style="top: 236mm; left: {{ $x }}mm; width: 60mm; text-align: center; font-weight: bold; font-size: 14pt">{{ preg_match('/\p{Arabic}/u', (string) $nama) ? $ar($nama) : $nama }}</div>
@endforeach

<div class="b latin" style="top: 263mm; left: 66mm; width: 74mm; font-size: 10.5pt">Serial No : {{ $serial }}</div>
@if ($qr)
    <div class="qr">
        <img src="{{ app(\App\Support\Dokumen\DokumenSantri::class)->qr($qr['url'], 320, 1) }}" style="width: 16mm; height: 16mm" alt="QR verifikasi">
        <div class="qr-kode" dir="ltr">{{ $qr['kode'] }}</div>
    </div>
@else
    <div class="contoh">CONTOH</div>
    <div class="aman" style="left: 24mm; top: 19mm; width: 164mm; height: 257mm"></div>
    <div class="aman" style="left: 141mm; top: 255mm; width: 36mm; height: 20mm"></div>
@endif
</body>
</html>
