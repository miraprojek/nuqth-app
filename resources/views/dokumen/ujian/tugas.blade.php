@php
    $baris = [];
    foreach ($tugas as $t) {
        $baris[] = $t->nama;
        foreach ($t->kebutuhan as $tgl => $n) {
            $baris[] = [\Illuminate\Support\Carbon::parse($tgl)->translatedFormat('l, d M'), $n,
                $t->petugas->filter(fn ($p) => $p->tanggal->toDateString() === $tgl)->map(fn ($p) => $p->pegawai?->nama() ?? $p->santri?->nama ?? $p->nama_lain)->implode(', ') ?: '–'];
        }
    }
@endphp
@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <x-pdf.tabel :kolom="[['Hari', 40], ['Kebutuhan', 22, 'n'], ['Petugas', null]]" :baris="$baris" kosong="Belum ada pembagian tugas." />
</div>
@include('dokumen.ujian._akhir')
