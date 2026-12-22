@include('dokumen.ujian._awal')
@foreach ($ruang as $nama => $daftar)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => 'Ruang '.$nama])
    <table class="grid">
        <thead><tr><th style="width:12mm">Kursi</th><th style="width:34mm">No. peserta</th><th>Nama</th><th style="width:28mm">Rombel</th></tr></thead>
        <tbody>@foreach ($daftar as $p)<tr><td class="tengah">{{ $p->kursi }}</td><td class="kode">{{ $p->no_peserta }}</td><td>{{ $p->santri->nama }}</td><td>{{ $p->kelas->nama }}</td></tr>@endforeach</tbody>
    </table>
    <p class="kecil">{{ $daftar->count() }} peserta</p>
</div>
@endforeach
@include('dokumen.ujian._akhir')
