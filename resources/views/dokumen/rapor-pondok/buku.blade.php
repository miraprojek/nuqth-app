{{--
    Buku Rapor Pondok TMI (Tahap 12D-1): satu PDF berisi bagian terpilih per santri —
    sampul, lembaga, identitas, pas-id, pas-ar, pas-en, asts, khs. QR verifikasi hanya di kaki lembar nilai (R./ASTS./KHS.).
--}}
<html>
<head>
    <meta charset="utf-8">
    <title>Rapor Pondok</title>
    @include('dokumen._gaya-akademik')
    @include('dokumen._layout-gaya')
</head>
<body>
@include('dokumen._layout-bingkai')
@foreach ($buku as $b)
    @foreach ($bagian as $bg)
        {{-- Di atas 14 baris (termasuk mapel umum) lembar dirapatkan supaya sampai 20 mapel tetap satu halaman per bahasa. --}}
        <div class="halaman @if (array_sum(array_map(fn ($g) => count($g['mapel']), $b['grup'])) + count($b['umum']) > 14) padat @endif @if ($bg === 'pas-ar') arab @endif">
            @if ($b['draf'] && ! in_array($bg, ['sampul', 'lembaga', 'identitas', 'asts'], true))
                <div class="draf">DRAF</div>
            @endif
            @include('dokumen.rapor-pondok.'.$bg, ['b' => $b])
        </div>
    @endforeach
@endforeach
</body>
</html>
