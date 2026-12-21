@php
    use App\Enums\Semester;
    $semesterLabel = fn (int $s): string => Semester::from($s)->getLabel();
@endphp
<html>
<head>
    <meta charset="utf-8">
    <title>Rapor</title>
    @include('dokumen._gaya-akademik')
</head>
<body>
@foreach ($rapor as $r)
    @php($d = $r['data'])
    <div class="halaman">
        @if ($r['draf'])
            <div class="draf">DRAF</div>
        @endif
        @include('dokumen._kop-akademik', ['unitNama' => $d['unit']['nama'] ?? null])
        <h1>{{ $pengaturan->judul ?: 'LAPORAN HASIL BELAJAR' }}</h1>
        <div class="sub">Tahun Ajaran {{ $d['tahun_ajaran'] }} · Semester {{ $semesterLabel((int) $d['semester']) }}</div>

        <table class="data">
            <tr>
                <td class="l">Nama {{ istilah('santri') }}</td><td>: <strong>{{ $d['santri']['nama'] }}</strong></td>
                <td class="l">Kelas</td><td>: {{ $d['kelas']['nama'] }}</td>
            </tr>
            <tr>
                <td class="l">NIS / NISN</td><td>: {{ $d['santri']['nis'] }} / {{ $d['santri']['nisn'] ?: '—' }}</td>
                <td class="l">Nomor rapor</td><td>: {{ $r['nomor'] ?? '—' }}</td>
            </tr>
        </table>

        <h2>A. Nilai Akademik</h2>
        <table class="grid">
            <thead>
            <tr>
                <th style="width:7mm">No</th>
                <th>Mata Pelajaran</th>
                <th style="width:12mm">KKM</th>
                <th style="width:15mm">Nilai</th>
                <th style="width:13mm">Predikat</th>
                <th style="width:22mm">Ketuntasan</th>
                <th>Capaian</th>
            </tr>
            </thead>
            <tbody>
            @php($kelompok = null)
            @foreach ($d['mapel'] as $i => $m)
                @if ($m['kelompok'] !== $kelompok)
                    @php($kelompok = $m['kelompok'])
                    <tr class="kelompok"><td colspan="7">{{ \App\Enums\KelompokMapel::from($kelompok)->getLabel() }}</td></tr>
                @endif
                <tr>
                    <td class="tengah">{{ $i + 1 }}</td>
                    <td>{{ $m['nama'] }}</td>
                    <td class="angka">{{ $m['kkm'] }}</td>
                    <td class="angka"><strong>{{ $m['nilai'] === null ? '—' : number_format((float) $m['nilai'], 0) }}</strong></td>
                    <td class="tengah">{{ $m['predikat'] ?? '—' }}</td>
                    <td class="tengah">
                        @if ($m['tuntas'] === true)<span class="tuntas">✓ Tuntas</span>
                        @elseif ($m['tuntas'] === false)<span class="belum">✗ Belum</span>
                        @else — @endif
                    </td>
                    <td class="kecil">{{ $m['deskripsi'] ?: ($m['predikat_label'] ?? '') }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3" class="kanan"><strong>Jumlah / Rata-rata</strong></td>
                <td class="angka"><strong>{{ number_format((float) $d['jumlah'], 0) }}</strong></td>
                <td colspan="3" class="angka">{{ $d['rata'] === null ? '—' : number_format((float) $d['rata'], 2, ',', '.') }}
                    @if ($pengaturan->tampilkan_peringkat && $d['peringkat'])
                        · Peringkat {{ $d['peringkat'] }} dari {{ $d['jumlah_santri'] }}
                    @endif
                </td>
            </tr>
            </tbody>
        </table>
        @include('dokumen._rapor-umum')

        <table style="width:100%; margin-top:3mm"><tr>
            <td style="width:50%; vertical-align:top; padding-right:3mm">
                <h2>B. Sikap</h2>
                <table class="grid">
                    <tr><th style="width:30mm">Predikat</th><th>Deskripsi</th></tr>
                    <tr>
                        <td class="tengah">{{ $r['predikat_sikap']?->getLabel() ?? '—' }}</td>
                        <td>{{ $r['sikap'] ?: '—' }}</td>
                    </tr>
                </table>
            </td>
            <td style="width:50%; vertical-align:top">
                <h2>C. Ketidakhadiran</h2>
                <table class="grid">
                    <tr><td>Sakit</td><td class="angka" style="width:20mm">{{ $d['kehadiran']['sakit'] }} hari</td></tr>
                    <tr><td>Izin</td><td class="angka">{{ $d['kehadiran']['izin'] }} hari</td></tr>
                    <tr><td>Tanpa keterangan</td><td class="angka">{{ $d['kehadiran']['alpa'] }} hari</td></tr>
                </table>
            </td>
        </tr></table>

        <h2>D. Catatan Wali Kelas</h2>
        <table class="grid"><tr><td style="height:12mm">{{ $r['catatan'] ?: '—' }}</td></tr></table>

        <table class="ttd">
            <tr>
                <td>Mengetahui,<br>Orang Tua/Wali<div class="ruang"></div>(................................)</td>
                <td>{{ $pondok['kota'] ? $pondok['kota'].', ' : '' }}{{ $tanggal }}<br>Wali Kelas<div class="ruang"></div><strong>{{ $d['wali_kelas'] ?? '................................' }}</strong></td>
            </tr>
            <tr>
                <td colspan="2">{{ $pengaturan->jabatan_kepala ?: 'Kepala '.($d['unit']['nama'] ?? 'Sekolah') }}<div class="ruang"></div><strong>{{ $d['unit']['kepala'] ?? '................................' }}</strong></td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
