{{-- Sampul Buku Laporan Hasil Belajar Santri (3 bahasa). --}}
@php($L = $b['lembaga'])
<x-pdf.sampul :logo="$pondok['logo'] ?? null" :lembaga="$L['nama']" :arab="$L['nama_arab']" :alamat="$L['alamat']" :bismillah="true"
    :judul="'BUKU LAPORAN'.PHP_EOL.'HASIL BELAJAR SANTRI'" judulArab="دفتر التقرير الدراسي" subjudul="Student Academic Report Book" :ket="array_filter([$L['unit']])"
    :kartu="[
        ['Nama Santri', $b['santri']['nama']],
        ...($b['santri']['nama_arab'] ? [['Nama Arab', \App\Support\Dokumen\ArabPdf::tampil($b['santri']['nama_arab'])]] : []),
        ['NIS / NISN', $b['santri']['nis'].' / '.($b['santri']['nisn'] ?: '–')],
        ['Kelas', $b['kelas']['nama']],
        ['Tahun Pelajaran', $b['tahun_ajaran']],
    ]" />
