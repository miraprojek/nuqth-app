{{-- Identitas Sekolah — 12 butir (units.identitas). --}}
@php
    $sk = $b['sekolah'];
    $baris = [
        ['Nama Sekolah', $sk['nama']], ['NPSN', $sk['npsn']], ['NIS/NSS/NDS', $sk['nss']], ['Alamat Sekolah', $sk['alamat']],
        ['Kode Pos', $sk['kode_pos']], ['Telepon', $sk['telepon']], ['Kelurahan/Desa', $sk['desa']], ['Kecamatan', $sk['kecamatan']],
        ['Kabupaten/Kota', $sk['kabupaten']], ['Provinsi', $sk['provinsi']], ['Website', $sk['website']], ['E-mail', $sk['email']],
    ];
@endphp
<div class="judul" style="margin: 10mm 0 6mm">IDENTITAS SEKOLAH</div>
<table class="daftar">
    @foreach ($baris as $i => $r)
        <tr><td class="no">{{ $i + 1 }}.</td><td class="l">{{ $r[0] }}</td><td class="t">:</td><td>{{ $r[1] ?: '–' }}</td></tr>
    @endforeach
</table>
<div class="qr-bawah" style="margin-top: 6mm"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" /></div>
