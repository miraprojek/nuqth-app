{{-- Daftar hadir pengawas (D-232): satu tabel per hari, dikelompokkan per sesi. --}}
@include('dokumen.ujian._awal')
@forelse ($hari as $tgl => $daftar)
@php
    $baris = [];
    $no = 0;
    foreach ($daftar->groupBy('sesi_ke') as $sesi => $orang) {
        $baris[] = 'Sesi '.$sesi;
        foreach ($orang as $p) {
            $baris[] = [++$no, $p->pegawai->nama(), $p->ruangSesi?->ruang->nama ?? 'Cadangan', $p->ruangSesi ? $p->ruangSesi->mulai->format('H.i').'–'.$p->ruangSesi->selesai->format('H.i') : '–', new \Illuminate\Support\HtmlString('<div style="padding-left: '.($no % 2 ? 0 : 21).'mm">'.$no.'.</div>')];
        }
    }
    $tanggal = \Illuminate\Support\Carbon::parse($tgl);
@endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $tanggal->translatedFormat('l, d F Y')])
    <x-pdf.tabel :kolom="[['No', 10, 'n'], ['Nama pengawas', null], ['Ruang', 38], ['Jam', 26, 'n'], ['Tanda tangan', 46]]" :tinggi="7.4" :baris="$baris">
        <x-pdf.ttd :kolom="[null, ['atas' => $kop['kota'].', '.$tanggal->translatedFormat('d F Y'), 'jabatan' => 'Ketua Panitia,', 'nama' => $ketua]]" />
    </x-pdf.tabel>
</div>
@empty
@include('dokumen.ujian._kosong', ['pesan' => 'Belum ada pengawas yang ditugaskan.'])
@endforelse
@include('dokumen.ujian._akhir')
