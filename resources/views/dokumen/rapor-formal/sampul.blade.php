{{-- Sampul rapor formal; Program & Konsentrasi Keahlian khusus SMK. --}}
<div class="sampul">
    <div style="height: 22mm"></div>
    <div class="judul" style="font-size: 17pt; color: #0B5D4B">LAPORAN<br>HASIL BELAJAR PESERTA DIDIK</div>
    <div class="judul" style="font-size: 12pt; margin-top: 4mm">{{ $b['jenjang'][0] }}<br>({{ $b['jenjang'][1] }})</div>
    @if ($b['smk'])
        <div class="tengah" style="margin-top: 3mm">
            Program Keahlian: <b>{{ $b['kelas']['program'] ?? '–' }}</b><br>
            Konsentrasi Keahlian: <b>{{ $b['kelas']['konsentrasi'] ?? '–' }}</b>
        </div>
    @endif
    <div style="height: 50mm"></div>
    <div class="tengah kecil">Nama Peserta Didik</div>
    <div class="kotak-nama">{{ mb_strtoupper($b['peserta']['nama']) }}</div>
    <div class="tengah kecil" style="margin-top: 3mm">NISN / NIS</div>
    <div class="kotak-nama">{{ $b['peserta']['nisn'] ?: '–' }} / {{ $b['peserta']['nis'] }}</div>
    <div style="height: 30mm"></div>
    <div class="tengah"><b>{{ mb_strtoupper($b['sekolah']['nama']) }}</b><br><span class="kecil">{{ collect([$b['sekolah']['alamat'], $b['sekolah']['kabupaten'], $b['sekolah']['provinsi']])->filter()->implode(', ') }}</span></div>
    <div class="qr-bawah" style="margin-top: 8mm"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" /></div>
</div>
