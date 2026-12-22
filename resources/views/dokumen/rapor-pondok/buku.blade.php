{{--
    Buku Rapor Pondok TMI (Tahap 12D-1): satu PDF berisi bagian terpilih per santri —
    sampul, lembaga, identitas, pas-id, pas-ar, pas-en, asts, khs. Setiap bagian memuat QR verifikasi (R./ASTS./KHS.).
--}}
<html>
<head>
    <meta charset="utf-8">
    <title>Rapor Pondok</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen.rapor-pondok._gaya')
</head>
<body>
@foreach ($buku as $b)
    @foreach ($bagian as $bg)
        <div class="halaman">
            @if ($b['draf'] && ! in_array($bg, ['sampul', 'lembaga', 'identitas', 'asts'], true))
                <div class="draf">DRAF</div>
            @endif
            @include('dokumen.rapor-pondok.'.$bg, ['b' => $b])
        </div>
    @endforeach
@endforeach
</body>
</html>
