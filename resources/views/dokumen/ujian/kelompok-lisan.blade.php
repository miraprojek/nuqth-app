@include('dokumen.ujian._awal')
@foreach ($kelompok as $k)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $k->nama])
    <table class="grid">
        <thead><tr><th style="width:10mm">Urut</th><th style="width:34mm">No. peserta</th><th>Nama</th><th style="width:30mm">Rombel</th></tr></thead>
        <tbody>@foreach ($k->peserta as $i => $p)<tr><td class="tengah">{{ $i + 1 }}</td><td class="kode">{{ $p->no_peserta }}</td><td>{{ $p->santri->nama }}</td><td>{{ $p->kelas->nama }}</td></tr>@endforeach</tbody>
    </table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
