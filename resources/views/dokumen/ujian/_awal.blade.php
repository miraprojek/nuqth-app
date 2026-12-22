{{-- Pembuka dokumen ujian (Tahap 12C-2, D-162): gaya akademik + JetBrains Mono untuk kode/nomor. --}}
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
    @include('dokumen._gaya-akademik')
    <style>
        @font-face { font-family: "JetBrains Mono"; font-weight: normal; src: url("{{ str_replace('\\', '/', resource_path('fonts/JetBrainsMono-Regular.ttf')) }}") format("truetype"); }
        @font-face { font-family: "JetBrains Mono"; font-weight: bold; src: url("{{ str_replace('\\', '/', resource_path('fonts/JetBrainsMono-Bold.ttf')) }}") format("truetype"); }
        .kode { font-family: "JetBrains Mono", "DejaVu Sans Mono", monospace; }
        .kotak { border: 1px solid #DDE5E1; padding: 3mm; }
        td.isi { height: 7mm; }
    </style>
</head>
<body>
<div class="kecil" style="position: fixed; bottom: -8mm; left: 0; right: 0;">{{ $event->nama }} · dicetak {{ now()->translatedFormat('d F Y H.i') }}</div>
@if (! empty($draf))<div class="draf">DRAF</div>@endif
