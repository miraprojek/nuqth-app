@php
    $baris = [];
    foreach ($jadwal as $tgl => $daftar) {
        $baris[] = \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('l, d F Y');
        foreach ($daftar as $j) {
            $baris[] = [$j->sesi_ke, $j->mulai->format('H.i').'–'.$j->selesai->format('H.i'), $j->mapel->nama, $j->tingkat, $j->kelas->map(fn ($k) => $k->kelasModel?->nama)->filter()->implode(', ')];
        }
    }
@endphp
@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <x-pdf.tabel :kolom="[['Sesi', 12, 'n'], ['Jam', 26, 'n'], ['Mata pelajaran', null], ['Tingkat', 16, 'n'], ['Rombel', 56]]" :baris="$baris" kosong="Belum ada jadwal ujian tulis." />
</div>
@include('dokumen.ujian._akhir')
