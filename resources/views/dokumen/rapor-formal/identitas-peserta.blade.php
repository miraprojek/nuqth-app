{{-- Identitas Peserta Didik — 17 butir + pas foto 3×4 + tanda tangan Kepala Sekolah. NIK tidak dicetak. --}}
@php
    $P = $b['peserta'];
    $baris = [
        ['1.', 'Nama Lengkap Peserta Didik', $P['nama']], ['2.', 'NISN / NIS', ($P['nisn'] ?: '–').' / '.$P['nis']],
        ['3.', 'Tempat, Tanggal Lahir', $P['ttl']], ['4.', 'Jenis Kelamin', $P['jk']], ['5.', 'Agama', $P['agama']],
        ['6.', 'Status dalam Keluarga', $P['status_keluarga']], ['7.', 'Anak ke', $P['anak_ke']], ['8.', 'Alamat Peserta Didik', $P['alamat']],
        ['9.', 'Nomor Telepon Rumah', $P['telepon']], ['10.', 'Sekolah Asal', $P['sekolah_asal']],
        ['11.', 'Diterima di sekolah ini', false], ['', 'Di kelas', $P['diterima_kelas']], ['', 'Pada tanggal', $P['diterima_tanggal']],
        ['12.', 'Nama Orang Tua', false], ['', 'a. Ayah', $P['ayah']], ['', 'b. Ibu', $P['ibu']],
        ['13.', 'Alamat Orang Tua', $P['alamat_ortu']], ['', 'Nomor Telepon', $P['telepon_ortu']],
        ['14.', 'Pekerjaan Orang Tua', false], ['', 'a. Ayah', $P['kerja_ayah']], ['', 'b. Ibu', $P['kerja_ibu']],
        ['15.', 'Nama Wali Peserta Didik', $P['wali']], ['16.', 'Alamat Wali Peserta Didik', $P['alamat_wali']],
        ['', 'Nomor Telepon', $P['telepon_wali']], ['17.', 'Pekerjaan Wali', $P['kerja_wali']],
    ];
@endphp
<div class="judul" style="margin: 4mm 0 4mm">IDENTITAS PESERTA DIDIK</div>
<table class="daftar rapat" style="font-size: 8.8pt">
    @foreach ($baris as $r)
        <tr>
            <td class="no">{{ $r[0] }}</td><td class="l" @if ($r[0] === '') style="padding-left: 6mm" @endif>{{ $r[1] }}</td>
            <td class="t">{{ $r[2] === false ? '' : ':' }}</td><td>{{ $r[2] === false ? '' : ($r[2] ?: '–') }}</td>
        </tr>
    @endforeach
</table>
<table class="ttd-rp">
    <tr>
        <td><table style="margin: 0 auto"><tr><td class="foto">@if ($P['foto'])<img src="{{ $P['foto'] }}" alt="">@else Pas foto<br>3 × 4 @endif</td></tr></table></td>
        <td>{{ $b['tanggal'] }}<br>Kepala Sekolah,<div class="ruang"></div>
            <span class="tebal-garis">{{ $b['kepala']['nama'] ?? '...................................' }}</span><br>
            @if ($b['kepala']['nip']) NIP. {{ $b['kepala']['nip'] }} @endif
        </td>
    </tr>
</table>
<div class="qr-bawah"><x-pdf.qr-verifikasi :kode="$b['qr']['rapor']['kode']" :url="$b['qr']['rapor']['url']" /></div>
