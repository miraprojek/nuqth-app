{{-- Pembuka dokumen ujian (D-162, D-232): kerangka resmi docs/STANDAR-PDF.md, potret atau lanskap ($lanskap dari DokumenUjian). --}}
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen._layout-gaya')
    <style>
        table.nilai th, table.nilai td { line-height: 1.1; }
        .kode { font-family: "JetBrains Mono", "DejaVu Sans Mono", monospace; }
        .kaki-ujian { position: fixed; bottom: -3.2mm; left: 0; right: 0; font-size: 6.4pt; line-height: 1; color: #5A6863; }
        .ket { margin: 0 0 1.5mm; line-height: 1.3; }
        .kotak-isi { border: .6pt solid #CBD5D1; padding: 2mm 2.6mm; line-height: 1.4; }
        .paragraf { text-align: justify; font-size: 9pt; line-height: 1.5; margin: 2mm 0; }
    </style>
</head>
<body>
@include('dokumen._layout-bingkai')
<div class="kaki-ujian">{{ $event->nama }} · dicetak {{ now()->translatedFormat('d F Y H.i') }}</div>
@if (! empty($draf))<div class="draf">DRAF</div>@endif
