{{--
    Rapor Umum Kurikulum Merdeka SMP/SMA/SMK (Tahap 12D-1): sampul, identitas sekolah (12), identitas peserta (17 + foto),
    laporan hasil belajar ber-QR R. per santri.
--}}
<html>
<head>
    <meta charset="utf-8">
    <title>Rapor</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen.rapor-pondok._gaya')
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; }
        table.nilai td.capaian { font-size: 7.8pt; text-align: justify; line-height: 1.35; }
        .sub-rf { font-weight: bold; margin: 3mm 0 1mm; }
        .tanggapan { border: 1px solid #161A19; height: 16mm; }
        .kecil { font-size: 8pt; color: #5A6863; }
        table.daftar.rapat td { padding: .9mm 1.5mm; }
        table.identitas td.l { width: 34mm; }
        .kotak-nama { width: 110mm; margin: 1mm auto 0; border: 1px solid #0B5D4B; padding: 2.5mm; text-align: center; font-weight: bold; font-size: 11pt; }
    </style>
</head>
<body>
@foreach ($buku as $b)
    @foreach ($bagian as $bg)
        <div class="halaman">
            @if ($b['draf'] && $bg === 'hasil-belajar')
                <div class="draf">DRAF</div>
            @endif
            @include('dokumen.rapor-formal.'.$bg, ['b' => $b])
        </div>
    @endforeach
@endforeach
</body>
</html>
