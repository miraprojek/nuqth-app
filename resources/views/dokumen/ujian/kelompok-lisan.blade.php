@include('dokumen.ujian._awal')
@forelse ($kelompok as $k)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $k->nama])
    <x-pdf.tabel :kolom="[['Urut', 12, 'n'], ['No. peserta', 38, 'kode'], ['Nama', null], ['Rombel', 32]]"
        :baris="$k->peserta->values()->map(fn ($p, $i) => [$i + 1, $p->no_peserta, $p->santri->nama, $p->kelas->nama])->all()" />
</div>
@empty
@include('dokumen.ujian._kosong')
@endforelse
@include('dokumen.ujian._akhir')
