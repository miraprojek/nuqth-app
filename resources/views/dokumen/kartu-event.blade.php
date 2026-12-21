<html>
<head>
    <meta charset="utf-8">
    <title>Kartu Peserta Ujian</title>
    @include('dokumen._gaya-akademik')
    <style>
        @page { margin: 8mm; }
        table.kartu-grid { width: 100%; border-collapse: separate; border-spacing: 2.5mm; page-break-after: always; }
        table.kartu-grid.akhir { page-break-after: auto; }
        td.kartu { width: 50%; height: 60mm; border: 1px solid #DDE5E1; border-top: 3px solid #0B5D4B; padding: 2.5mm 3mm; vertical-align: top; }
        td.kartu, td.kartu div, td.kartu td { line-height: 1.15; }
        .judul { font-weight: bold; color: #0B5D4B; font-size: 8.5pt; }
        .no { font-family: "DejaVu Sans Mono", monospace; font-size: 12.5pt; font-weight: bold; color: #161A19; margin: 1.2mm 0 1mm; }
        .kode { font-family: "DejaVu Sans Mono", monospace; font-size: 10pt; font-weight: bold; letter-spacing: 1pt; background: #E3F1EC; padding: .4mm 1.5mm; }
        .isi td { padding: .1mm 0; font-size: 8pt; vertical-align: top; }
        .isi td.l { width: 15mm; color: #5A6863; }
        .qr { width: 28mm; text-align: center; vertical-align: top; }
        .qr img { width: 27mm; height: 27mm; }
    </style>
</head>
<body>
@foreach ($kartu->chunk(8) as $lembar)
    <table class="kartu-grid {{ $loop->last ? 'akhir' : '' }}">
        @foreach ($lembar->chunk(2) as $baris)
            <tr>
                @foreach ($baris as $k)
                    @php $p = $k['p']; @endphp
                    <td class="kartu">
                        <div class="judul">KARTU PESERTA UJIAN · {{ $pondok['nama'] }}</div>
                        <div class="kecil">{{ $event->nama }} · {{ $event->tahunAjaran->nama }} · Semester {{ $event->semester->getLabel() }}</div>
                        <table style="width:100%; border-collapse:collapse"><tr>
                            <td style="vertical-align:top">
                                <div class="no">{{ $p->no_peserta }}</div>
                                <table class="isi">
                                    <tr><td class="l">Nama</td><td><strong>{{ \Illuminate\Support\Str::limit($p->santri->nama, 44) }}</strong></td></tr>
                                    <tr><td class="l">NIS</td><td>{{ $p->santri->nis }}</td></tr>
                                    <tr><td class="l">Kelas</td><td>{{ $p->kelas->nama }}</td></tr>
                                    <tr><td class="l">Ruang</td><td>{{ $p->ruang ? $p->ruang->nama.' · kursi '.$p->kursi : 'Lihat pengumuman' }}</td></tr>
                                    @if ($pakaiCbt)<tr><td class="l">Kode CBT</td><td><span class="kode">{{ $p->kode_akses }}</span></td></tr>@endif
                                </table>
                            </td>
                            <td class="qr"><img src="{{ $k['qr'] }}" alt=""></td>
                        </tr></table>
                        <div class="kecil" style="margin-top:.8mm">QR untuk pemeriksaan identitas.@if ($pakaiCbt) Kode CBT bersifat pribadi.@endif</div>
                    </td>
                @endforeach
                @if ($baris->count() === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
