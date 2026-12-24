@php
    $baris = [];
    foreach ($tugas as $kunci => $daftar) {
        [$tgl, $sesi] = explode('|', $kunci);
        $baris[] = \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('l, d F Y').' · sesi '.$sesi;
        foreach ($daftar->groupBy(fn ($p) => $p->ruangSesi?->ruang->nama ?? 'Cadangan') as $ruang => $orang) {
            $baris[] = [$ruang, $orang->map(fn ($p) => $p->pegawai->nama())->implode(', ')];
        }
    }
@endphp
@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <x-pdf.tabel :kolom="[['Ruang', 48], ['Pengawas', null]]" :baris="$baris" kosong="Belum ada pengawas yang ditugaskan." />
</div>
@include('dokumen.ujian._akhir')
