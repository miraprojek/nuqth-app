{{--
    Lembar potong A4 (D-232): kartu dan label sama besar dalam kisi $kolom × $baris berukuran $lebar × $tinggi mm, dengan garis potong putus-putus.
    $isi: list data; $sel: view satu kartu (menerima $k). Semua posisi absolut dari kiri atas kartu supaya jumlah halaman pasti.
--}}
@php
    $kiri = (210 - $kolom * $lebar) / 2;
    $atas = (297 - $baris * $tinggi) / 2;
    $lembar = array_chunk($isi, $kolom * $baris);
@endphp
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen._layout-gaya')
    <style>
        @page { margin: 0; }
        body { margin: 0; line-height: 1.15; }
        .lembar { position: relative; width: 210mm; height: 296mm; page-break-after: always; }
        .lembar.akhir { page-break-after: auto; }
        .potong, .sel, .sel .p { position: absolute; }
        .sel { width: {{ $lebar }}mm; height: {{ $tinggi - .2 }}mm; }
        .kode { font-family: "JetBrains Mono", "DejaVu Sans Mono", monospace; }
        .pita { left: 3mm; top: 3mm; width: {{ $lebar - 6 }}mm; height: 9mm; background: #0B5D4B; border-bottom: .7mm solid #C9A227; }
        .pita-logo { left: 4mm; top: 3.8mm; width: 7.4mm; height: 7.4mm; }
        .pita-judul { left: 13mm; top: 4.1mm; width: {{ $lebar - 17 }}mm; color: #FFFFFF; font-size: 7.6pt; font-weight: bold; letter-spacing: .4pt; line-height: 1; white-space: nowrap; }
        .pita-sub { left: 13mm; top: 8.1mm; width: {{ $lebar - 17 }}mm; color: #E3F1EC; font-size: 5.6pt; line-height: 1; white-space: nowrap; }
        .kecil { font-size: 5.8pt; line-height: 1.2; }
        table.rinci { border-collapse: collapse; }
        table.rinci td { padding: 0 0 .5mm; font-size: 7pt; line-height: 1.1; vertical-align: top; }
        table.rinci td.l { width: 12mm; color: #5A6863; }
        .kotak-l { font-size: 5.2pt; color: #5A6863; line-height: 1; }
    </style>
</head>
<body>
@foreach ($lembar as $daftar)
    <div class="lembar{{ $loop->last ? ' akhir' : '' }}">
        @for ($i = 0; $i <= $kolom; $i++)<div class="potong" style="left: {{ $kiri + $i * $lebar }}mm; top: {{ $atas }}mm; height: {{ $baris * $tinggi }}mm; width: 0; border-left: .4pt dashed #5A6863"></div>@endfor
        @for ($i = 0; $i <= $baris; $i++)<div class="potong" style="left: {{ $kiri }}mm; top: {{ $atas + $i * $tinggi }}mm; width: {{ $kolom * $lebar }}mm; height: 0; border-top: .4pt dashed #5A6863"></div>@endfor
        @foreach ($daftar as $i => $k)
            <div class="sel" style="left: {{ $kiri + ($i % $kolom) * $lebar }}mm; top: {{ $atas + intdiv($i, $kolom) * $tinggi }}mm">@include($sel, ['k' => $k])</div>
        @endforeach
    </div>
@endforeach
@if ($lembar === [])<p class="tengah" style="padding-top: 40mm">Belum ada data untuk dokumen ini.</p>@endif
</body>
</html>
