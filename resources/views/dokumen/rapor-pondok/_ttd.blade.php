{{-- Tanda tangan Orang Tua · Mudir · Wali Kelas + strip QR. $bahasa: id|en; versi Arab memakai blok sendiri di pas-ar. --}}
@php
    use App\Support\Dokumen\NomorPegawai;
    $en = ($bahasa ?? 'id') === 'en';
    $ortu = ['jabatan' => $en ? 'Parent / Guardian' : 'Orang Tua / Wali Santri'];
    $kepala = ['atas' => $en ? 'Acknowledged by,' : 'Mengetahui,', 'jabatan' => $en ? 'Director' : $b['lembaga']['jabatan'], 'nama' => $b['mudir']['nama'], 'nomor' => NomorPegawai::label($b['mudir']['niy'])];
    $wali = ['atas' => $en ? $b['tanggal']['en'] : $b['tanggal']['id'], 'jabatan' => $en ? 'Homeroom Teacher' : 'Wali Kelas', 'nama' => $b['wali_kelas']['nama'], 'nomor' => NomorPegawai::label($b['wali_kelas']['niy'])];
@endphp
<x-pdf.ttd :kolom="($mudir ?? true) ? [$ortu, $kepala, $wali] : [$ortu, $wali]" :qr="$qr" :bahasa="$bahasa ?? 'id'" />
