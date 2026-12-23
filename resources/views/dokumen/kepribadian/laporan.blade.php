{{-- Laporan Kepribadian Santri (Tahap 12E-3), sasaran 2 halaman A4. Semua isi dari $d (beku saat terbit); jangan mengambil data lain di sini. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Format\AngkaId;
    $p = fn (?float $n): string => $n === null ? '–' : AngkaId::persen($n, 0);
@endphp
@section('judul-berkas', 'Laporan Kepribadian Santri')
@section('kelas-body', 'padat')
@section('gaya')
<style>
    .lembar + .lembar { page-break-before: always; }
    table.identitas td.v { width: auto; }
    table.identitas td.f { width: 30mm; padding: 1mm 0 0; }
    table.kpi { width: 100%; border-collapse: collapse; margin: 1.5mm 0 1mm; }
    table.kpi td { border: .6pt solid #CBD5D1; background: #F8FAF9; padding: 1.4mm 2.4mm; width: 25%; height: 12mm; vertical-align: top; line-height: 1.05; }
    table.kpi .l { color: #5A6863; font-size: 7pt; }
    table.kpi .v { font-size: 13pt; font-weight: bold; color: #0B5D4B; font-variant-numeric: tabular-nums; }
    .padat table.nilai td, .padat table.nilai th { padding: 3px 5px; }
    .padat table.kotak td, .padat table.kotak th { padding: 3px 5px; }
    table.nilai td.isi { line-height: 1.25; }
    .sub { text-align: left; font-weight: bold; color: #0B5D4B; margin: 0 0 .8mm; }
    .kosong { color: #5A6863; margin: .5mm 0 1mm; }
    .baik { border: .6pt solid #0B5D4B; background: #EBF3F0; padding: 1.6mm 2.4mm; margin-top: 1.4mm; font-weight: bold; color: #0B5D4B; }
    .catatan { border: .6pt solid #CBD5D1; padding: 1.4mm 2.4mm; margin-bottom: 1.4mm; line-height: 1.35; }
    .catatan .sub { margin-bottom: .5mm; }
    .tanggapan { height: 17mm; }
</style>
@endsection
@section('isi')
@foreach ($lembar as $x)
@php(['d' => $d, 'qr' => $qr] = $x)
@php([$i, $h, $a, $t, $k, $pot] = [$d['identitas'], $d['kehadiran'], $d['asrama'], $d['tahfidz'], $d['akhlak'], $d['talenta']['potensi']])
<div class="lembar">
    @if ($qr === null)<div class="draf">DRAF</div>@endif
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$d['kop']['unit']" :atas="$d['kop']['yayasan']" :npsn="$d['kop']['npsn']" :alamat="$d['kop']['alamat']" :kontak="$d['kop']['kontak']" />
    <div class="judul">LAPORAN KEPRIBADIAN {{ mb_strtoupper(istilah('santri')) }}</div>
    <div class="subjudul">Tahun Pelajaran {{ $d['periode']['tahun'] }} · Semester {{ $d['periode']['semester'] }}</div>
    @php($id = [['Nama', $i['nama']], ['NIS / NISN', $i['nis'].' / '.($i['nisn'] ?: '–')], ['Jenis kelamin', $i['jk']], ['Kelas pondok', $i['pondok']], ['Kelas formal', $i['formal']], ['Asrama / kamar', $i['asrama']], [istilah('musyrif'), $d['pejabat']['musyrif']['nama']], ['Wali kelas', $d['pejabat']['wali_kelas']['nama']]])
    <table class="identitas">
        @foreach ($id as $n => $r)
            <tr><td class="l">{{ $r[0] }}</td><td class="t">:</td><td class="v">{{ $r[1] ?: '–' }}</td>@if ($n === 0)<td class="f" rowspan="{{ count($id) }}"><x-pdf.pas-foto :src="$i['foto']" /></td>@endif</tr>
        @endforeach
    </table>
    <table class="kpi"><tr>
        <td><div class="l">Kehadiran di kelas</div><div class="v">{{ $p($h['persen']) }}</div></td>
        <td><div class="l">Kehadiran di asrama</div><div class="v">{{ $p($a['persen']) }}</div></td>
        <td><div class="l">Hafalan</div><div class="v">{{ $t['juz_penuh'] }} juz</div></td>
        <td><div class="l">Prestasi semester ini</div><div class="v">{{ $d['prestasi']['total'] }}</div></td>
    </tr></table>

    <div class="bar">1. Ibadah dan kedisiplinan</div>
    <table class="nilai">
        <tr><th style="text-align: left">Presensi</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Pulang</th><th>Alpa</th><th>Persen hadir</th></tr>
        <tr><td>Kelas (hari)</td><td class="n">{{ $h['hadir'] + $h['dispensasi'] }}</td><td class="n">{{ $h['izin'] }}</td><td class="n">{{ $h['sakit'] }}</td><td class="n">–</td><td class="n">{{ $h['alpa'] }}</td><td class="n">{{ $p($h['persen']) }}</td></tr>
        <tr class="zebra"><td>Asrama, malam dan subuh (sesi)</td><td class="n">{{ $a['hadir'] }}</td><td class="n">{{ $a['izin'] }}</td><td class="n">{{ $a['sakit'] }}</td><td class="n">{{ $a['pulang'] }}</td><td class="n">{{ $a['alpa'] }}</td><td class="n">{{ $p($a['persen']) }}</td></tr>
    </table>
    @if ($h['kembali'] > 0)<div class="kecil" style="margin-top: .8mm">Kembali ke pondok setelah libur atau izin: {{ $h['kembali'] }} kali, {{ $h['terlambat'] === 0 ? 'selalu tepat waktu' : $h['terlambat'].' kali terlambat' }}.</div>@endif
    @if ($d['kebiasaan']['hari'] > 0)
        <table class="nilai" style="margin-top: 1.4mm">
            <tr><th style="text-align: left" colspan="{{ count($d['kebiasaan']['butir']) }}">Kebiasaan baik, persentase dari {{ $d['kebiasaan']['hari'] }} hari catatan</th></tr>
            <tr>@foreach ($d['kebiasaan']['butir'] as $b)<td class="n" style="white-space: normal; font-size: 7.2pt; color: #5A6863">{{ $b['label'] }}</td>@endforeach</tr>
            <tr>@foreach ($d['kebiasaan']['butir'] as $b)<td class="n"><strong>{{ $p($b['nilai']) }}</strong></td>@endforeach</tr>
        </table>
    @else
        <div class="kosong">Catatan kebiasaan harian belum tersedia pada semester ini.</div>
    @endif

    <div class="bar">2. Tahfidz Al-Qur'an</div>
    <table class="nilai">
        <tr><td style="width: 34%">Capaian hafalan</td><td><strong>{{ $t['juz_penuh'] }} juz penuh</strong>, {{ AngkaId::nilai($t['ayat_hafal'], 0) }} ayat ({{ AngkaId::persen($t['persen_total']) }} mushaf)</td></tr>
        <tr class="zebra"><td>Target</td><td>{{ $t['target'] === null ? 'Belum ditetapkan' : $t['target'].', tercapai '.AngkaId::persen($t['persen_target']) }}</td></tr>
        <tr><td>Setoran semester ini</td><td>{{ $t['jumlah'] }} kali: ziyadah {{ $t['ziyadah'] }}, murajaah {{ $t['murajaah'] }}, tasmi' {{ $t['tasmi'] }}. Hafalan baru {{ AngkaId::nilai($t['ayat_baru'], 0) }} ayat</td></tr>
        <tr class="zebra"><td>Rata-rata nilai</td><td>Kelancaran {{ AngkaId::nilai($t['kelancaran'], 1) }}, tajwid {{ AngkaId::nilai($t['tajwid'], 1) }}. Lulus {{ $t['lulus'] }} dari {{ $t['jumlah'] }} setoran</td></tr>
        <tr><td>Bukti rekaman suara</td><td>{{ $t['rekaman'] === 0 ? 'Belum ada rekaman' : $t['rekaman'].' setoran, dapat didengarkan '.mb_strtolower(istilah('wali')).' di Portal' }}</td></tr>
    </table>

    <div class="utuh">
        <div class="bar">3. Akhlak dan pembinaan</div>
        @if ($k['predikat'] !== [])
            <table class="nilai">
                <tr>@foreach ($k['predikat'] as $b)<th>{{ $b['label'] }}</th>@endforeach @if ($k['sikap'])<th>Sikap umum</th>@endif</tr>
                <tr>@foreach ($k['predikat'] as $b)<td class="n"><strong>{{ $b['huruf'] }}</strong> ({{ $b['nilai'] }})</td>@endforeach @if ($k['sikap'])<td class="n">{{ $k['sikap'] }}</td>@endif</tr>
            </table>
        @else
            <div class="kosong">{{ $k['sikap'] ? 'Predikat sikap: '.$k['sikap'].'.' : 'Predikat akhlak mengikuti rapor dan belum tersedia.' }}</div>
        @endif
        @if ($k['pelanggaran']['jumlah'] === 0)
            <div class="baik">✓ Tidak ada catatan pelanggaran pada semester ini.</div>
        @else
            <div class="kecil" style="margin-top: 1mm; font-size: 8pt">Catatan pelanggaran: {{ $k['pelanggaran']['jumlah'] }} kali, total {{ $k['pelanggaran']['poin'] }} poin. Rinciannya dapat ditanyakan langsung kepada wali kelas.</div>
        @endif
    </div>

    <div class="bar">4. Prestasi</div>
    @if ($d['prestasi']['total'] === 0)
        <div class="kosong">Belum ada prestasi yang tercatat pada semester ini.</div>
    @else
        <table class="nilai">
            <tr><th style="text-align: left">Prestasi</th><th>Bidang</th><th>Tingkat</th><th>Peringkat</th><th>Tanggal</th></tr>
            @foreach ($d['prestasi']['daftar'] as $r)
                <tr @class(['zebra' => $loop->even])><td class="isi"><strong>{{ $r['judul'] }}</strong>@if ($r['penyelenggara'])<br><span class="kecil">{{ $r['penyelenggara'] }}</span>@endif</td><td class="isi">{{ $r['bidang'] }}</td><td class="n">{{ $r['tingkat'] }}</td><td class="n">{{ $r['peringkat'] ?: '–' }}</td><td class="n">{{ $r['tanggal'] }}</td></tr>
            @endforeach
        </table>
        <div class="kecil" style="margin-top: .8mm">Rekap: {{ implode(', ', array_map(fn (array $r): string => $r['tingkat'].' '.$r['jumlah'], $d['prestasi']['rekap'])) }}.@if ($d['prestasi']['total'] > count($d['prestasi']['daftar'])) {{ $d['prestasi']['total'] - count($d['prestasi']['daftar']) }} prestasi lain tidak dimuat di tabel.@endif</div>
    @endif

    <div class="utuh">
        <div class="bar">5. Talenta, kegiatan, dan amanah</div>
        <table class="nilai">
            <tr><td style="width: 34%">Ekstrakurikuler</td><td class="isi">@forelse ($d['talenta']['ekskul'] as $e)<div>{{ $e['nama'] }} ({{ $e['peran'] }}{{ $e['nilai'] ? ', nilai '.$e['nilai'] : '' }})</div>@empty Belum mengikuti ekstrakurikuler @endforelse</td></tr>
            <tr class="zebra"><td>Organisasi dan amanah</td><td class="isi">{{ $d['talenta']['amanah'] ?: '–' }}</td></tr>
            @if ($pot !== null)
                @if ($pot['kecerdasan'] !== [])<tr><td>Kecerdasan menonjol</td><td class="isi">{{ implode(', ', $pot['kecerdasan']) }}{{ $pot['profil'] ? ' · '.$pot['profil'] : '' }}</td></tr>@endif
                @if ($pot['gaya_belajar'])<tr class="zebra"><td>Gaya belajar</td><td class="isi">{{ $pot['gaya_belajar'] }}</td></tr>@endif
                @if ($pot['eq'] !== [])<tr><td>Kekuatan emosional</td><td class="isi">{{ implode(', ', $pot['eq']) }}</td></tr>@endif
                @if ($pot['sq'] !== [])<tr class="zebra"><td>Kekuatan spiritual</td><td class="isi">{{ implode(', ', $pot['sq']) }}</td></tr>@endif
                @if ($pot['saran'] !== [])<tr><td>Saran pengembangan</td><td class="isi">@foreach ($pot['saran'] as $r)<div>• {{ $r }}</div>@endforeach</td></tr>@endif
            @endif
            @if ($d['talenta']['catatan'])<tr class="zebra"><td>Catatan talenta</td><td class="isi">{{ $d['talenta']['catatan'] }}</td></tr>@endif
        </table>
        @if ($pot !== null)<div class="kecil" style="margin-top: .8mm">Bagian potensi diringkas dari profil yang disetujui guru BK. Hasilnya gambaran kecenderungan, bukan batas kemampuan.</div>@endif
    </div>

    <div class="utuh">
        <div class="bar">6. Catatan pembina dan tanggapan orang tua</div>
        <div class="catatan"><div class="sub">{{ istilah('musyrif') }}</div>{{ $d['catatan']['musyrif'] ?: '–' }}</div>
        <div class="catatan"><div class="sub">Wali kelas</div>{{ $d['catatan']['wali_kelas'] ?: '–' }}</div>
        <div class="catatan tanggapan"><div class="sub">Tanggapan orang tua</div></div>
        @php($ttd = array_values(array_filter([
            ['jabatan' => istilah('wali'), 'nama' => null],
            $d['pejabat']['musyrif']['nama'] ? ['jabatan' => istilah('musyrif'), ...$d['pejabat']['musyrif']] : null,
            ['jabatan' => 'Wali Kelas', ...$d['pejabat']['wali_kelas']],
            $d['pejabat']['kepala'],
        ])))
        <div style="text-align: right; font-size: 8pt; margin-top: 1.5mm">{{ $d['tanggal'] }}</div>
        <x-pdf.ttd :qr="$qr" :kolom="$ttd" />
    </div>
</div>
@endforeach
@endsection
