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
@include('dokumen.rapor-formal._kop')
<div class="judul">IDENTITAS PESERTA DIDIK</div>
<table class="daftar rapat">
    @foreach ($baris as $r)
        <tr>
            <td class="no">{{ $r[0] }}</td><td class="l @if ($r[0] === '') anak @endif">{{ $r[1] }}</td>
            <td class="t">{{ $r[2] === false ? '' : ':' }}</td><td>{{ $r[2] === false ? '' : ($r[2] ?: '–') }}</td>
        </tr>
    @endforeach
</table>
<div style="height: 3mm"></div>
<x-pdf.ttd :kolom="[['atas' => $b['tanggal'], 'jabatan' => 'Kepala Sekolah', 'nama' => $b['kepala']['nama'], 'nomor' => \App\Support\Dokumen\NomorPegawai::label($b['kepala']['nip'], 'NIP')]]">
    <x-pdf.pas-foto :src="$P['foto']" />
</x-pdf.ttd>
