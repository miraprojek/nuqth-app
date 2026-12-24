@include('dokumen.ujian._awal')
@forelse ($majelis as $m)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $m->pos->kode.' '.$m->pos->mapel->nama.' · '.$m->kelompok->nama])
    <x-pdf.identitas :kiri="[['Hari, tanggal', $m->tanggal->translatedFormat('l, d F Y')]]" :kanan="[['Sesi', $m->sesi_ke.' · '.$m->mulai->format('H.i').'–'.$m->selesai->format('H.i').($m->pos->ruang ? ' · '.$m->pos->ruang->nama : '')]]" />
    <x-pdf.tabel :kolom="[['Giliran', 16, 'n'], ['± Jam', 20, 'n'], ['No. peserta', 38, 'kode'], ['Nama', null], ['Rombel', 28]]"
        :baris="$m->giliran->map(fn ($g) => [$g->nomor, $g->jam_rencana?->format('H.i'), $g->peserta->no_peserta, $g->peserta->santri->nama, $g->peserta->kelas->nama])->all()" />
</div>
@empty
@include('dokumen.ujian._kosong')
@endforelse
@include('dokumen.ujian._akhir')
