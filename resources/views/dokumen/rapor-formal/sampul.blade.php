{{-- Sampul rapor formal; Program & Konsentrasi Keahlian khusus SMK. --}}
<x-pdf.sampul :logo="$pondok['logo'] ?? null" :lembaga="mb_strtoupper($b['sekolah']['nama'])" :alamat="$b['sekolah']['alamat_lengkap']"
    :judul="'LAPORAN HASIL BELAJAR'.PHP_EOL.'PESERTA DIDIK'" :ket="[$b['jenjang'][0].' ('.$b['jenjang'][1].')']"
    :kartu="[
        ['Nama Peserta Didik', mb_strtoupper($b['peserta']['nama'])],
        ['NISN / NIS', ($b['peserta']['nisn'] ?: '–').' / '.$b['peserta']['nis']],
        ['Kelas', $b['kelas']['nama']],
        ...($b['smk'] ? [['Program Keahlian', $b['kelas']['program']], ['Konsentrasi Keahlian', $b['kelas']['konsentrasi']]] : []),
        ['Tahun Pelajaran', $b['tahun_ajaran']],
    ]" />
