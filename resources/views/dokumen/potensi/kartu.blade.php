{{-- Kartu akses angket (Tahap 12E-1), 8 per halaman. Tanpa kata sandi dan token: santri masuk memakai akunnya sendiri. --}}
<html>
<head>
    <meta charset="utf-8">
    <title>Kartu Akses Angket</title>
    @include('dokumen._gaya-akademik')
    <style>
        @page { margin: 8mm; }
        table.kartu-grid { width: 100%; border-collapse: separate; border-spacing: 2.5mm; page-break-after: always; }
        table.kartu-grid.akhir { page-break-after: auto; }
        td.kartu { width: 50%; height: 60mm; border: 1px solid #DDE5E1; border-top: 3px solid #0B5D4B; padding: 2.5mm 3mm; vertical-align: top; }
        td.kartu, td.kartu div, td.kartu td { line-height: 1.2; }
        .judul { font-weight: bold; color: #0B5D4B; font-size: 8.5pt; }
        .isi td { padding: .5mm 0; font-size: 8.5pt; vertical-align: top; }
        .isi td.l { width: 19mm; color: #5A6863; }
        .qr { width: 28mm; text-align: center; vertical-align: top; }
        .qr img { width: 27mm; height: 27mm; }
    </style>
</head>
<body>
@foreach (array_chunk($peserta, 8) as $lembar)
    <table class="kartu-grid {{ $loop->last ? 'akhir' : '' }}">
        @foreach (array_chunk($lembar, 2) as $baris)
            <tr>
                @foreach ($baris as $p)
                    <td class="kartu">
                        <div class="judul">KARTU AKSES ANGKET · {{ $sesi->unit->nama }}</div>
                        <div class="kecil">{{ $sesi->nama }}</div>
                        <table style="width: 100%; border-collapse: collapse; margin-top: 2mm"><tr>
                            <td style="vertical-align: top"><table class="isi">
                                <tr><td class="l">Nama</td><td><strong>{{ \Illuminate\Support\Str::limit($p['nama'], 44) }}</strong></td></tr>
                                <tr><td class="l">NIS</td><td>{{ $p['nis'] }}</td></tr>
                                <tr><td class="l">Kelas</td><td>{{ $kelas->nama }}</td></tr>
                                <tr><td class="l">Masuk pakai</td><td>{{ ! $p['akun'] ? 'Akun belum dibuat, hubungi admin' : ($p['masuk'] ? 'NISN '.$p['masuk'] : 'Email akun') }}</td></tr>
                                <tr><td class="l">Dibuka</td><td>{{ $sesi->mulai?->translatedFormat('j M Y H.i') ?? 'Sekarang' }}{{ $sesi->selesai ? ' s.d. '.$sesi->selesai->translatedFormat('j M Y H.i') : '' }}</td></tr>
                            </table></td>
                            <td class="qr"><img src="{{ $qr }}" alt=""></td>
                        </tr></table>
                        <div class="kecil" style="margin-top: 1.5mm">Pindai QR, lalu masuk dengan kata sandi akun Anda sendiri.</div>
                    </td>
                @endforeach
                @if (count($baris) === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
