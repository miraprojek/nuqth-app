{{--
    Rapor Umum Kurikulum Merdeka SMP/SMA/SMK (Tahap 12D-1): sampul, identitas sekolah (12), identitas peserta (17 + foto),
    laporan hasil belajar per santri. QR verifikasi hanya di kaki laporan hasil belajar.
--}}
<html>
<head>
    <meta charset="utf-8">
    <title>Rapor</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen._layout-gaya')
    <style>
        table.nilai td.capaian { font-size: 7.6pt; line-height: 1; }
        table.daftar.rapat td { padding: 1.05mm 1.5mm; font-size: 8.8pt; }
        table.daftar.rapat td.anak { padding-left: 6mm; }
    </style>
</head>
<body>
@include('dokumen._layout-bingkai')
@foreach ($buku as $b)
    @foreach ($bagian as $bg)
        <div class="halaman padat">
            @if ($b['draf'] && $bg === 'hasil-belajar')
                <div class="draf">DRAF</div>
            @endif
            @include('dokumen.rapor-formal.'.$bg, ['b' => $b])
        </div>
    @endforeach
@endforeach
</body>
</html>
