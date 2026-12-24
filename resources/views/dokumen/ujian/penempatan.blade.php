@include('dokumen.ujian._awal')
@forelse ($ruang as $nama => $daftar)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $nama])
    <x-pdf.tabel :kolom="[['Kursi', 14, 'n'], ['No. peserta', 38, 'kode'], ['Nama', null], ['Rombel', 32]]"
        :baris="$daftar->map(fn ($p) => [$p->kursi, $p->no_peserta, $p->santri->nama, $p->kelas->nama])->all()">
        <p class="kecil">{{ $daftar->count() }} peserta</p>
    </x-pdf.tabel>
</div>
@empty
@include('dokumen.ujian._kosong', ['pesan' => 'Belum ada peserta yang ditempatkan di ruang.'])
@endforelse
@include('dokumen.ujian._akhir')
