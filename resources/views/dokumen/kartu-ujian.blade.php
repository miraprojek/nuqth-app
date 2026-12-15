<html>
<head>
    <meta charset="utf-8">
    <title>Kartu Peserta Ujian</title>
    @include('dokumen._gaya-akademik')
    <style>
        @page { margin: 10mm; }
        table.kartu-grid { width: 100%; border-collapse: separate; border-spacing: 3mm; }
        td.kartu { width: 50%; border: 1px solid #D9EAE7; border-top: 3px solid #006D63; padding: 3mm; vertical-align: top; }
        .judul { font-weight: bold; color: #006D63; font-size: 9pt; }
        .kode { font-family: "DejaVu Sans Mono", monospace; font-size: 15pt; letter-spacing: 2pt; font-weight: bold; color: #0B2824; background: #E5F6F4; padding: 1mm 2mm; }
    </style>
</head>
<body>
<table class="kartu-grid">
    @foreach ($peserta->chunk(2) as $baris)
        <tr>
            @foreach ($baris as $p)
                <td class="kartu">
                    <div class="judul">KARTU PESERTA CBT · {{ $pondok['nama'] }}</div>
                    <div class="kecil">{{ $ujian->judul }} · {{ $ujian->mapel?->nama }}</div>
                    <table class="data" style="margin-top:1.5mm">
                        <tr><td class="l" style="width:22mm">Nama</td><td>: <strong>{{ $p->santri?->nama }}</strong></td></tr>
                        <tr><td class="l">NIS</td><td>: {{ $p->santri?->nis }}</td></tr>
                        <tr><td class="l">Kelas</td><td>: {{ $p->kelas?->nama }}</td></tr>
                        <tr><td class="l">Jadwal</td><td>: {{ $ujian->mulai?->translatedFormat('d M Y H:i') }} · {{ $ujian->durasi_menit }} menit</td></tr>
                        <tr><td class="l">Kode akses</td><td>: <span class="kode">{{ $p->kode_akses }}</span></td></tr>
                    </table>
                    <div class="kecil" style="margin-top:1.5mm">Masuk di {{ $url }} dengan NIS + kode akses + token dari pengawas. Jangan bagikan kartu ini.</div>
                </td>
            @endforeach
            @if ($baris->count() === 1)<td></td>@endif
        </tr>
    @endforeach
</table>
</body>
</html>
