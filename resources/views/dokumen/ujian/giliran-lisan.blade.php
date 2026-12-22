@include('dokumen.ujian._awal')
@foreach ($majelis as $m)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $m->pos->kode.' '.$m->pos->mapel->nama.' · '.$m->kelompok->nama])
    <p class="kecil">{{ $m->tanggal->translatedFormat('l, d M Y') }} · sesi {{ $m->sesi_ke }} · {{ $m->mulai->format('H.i') }}–{{ $m->selesai->format('H.i') }}@if ($m->pos->ruang) · {{ $m->pos->ruang->nama }}@endif</p>
    <table class="grid">
        <thead><tr><th style="width:14mm">Giliran</th><th style="width:20mm">± Jam</th><th style="width:34mm">No. peserta</th><th>Nama</th><th style="width:26mm">Rombel</th></tr></thead>
        <tbody>@foreach ($m->giliran as $g)<tr><td class="tengah">{{ $g->nomor }}</td><td class="tengah">{{ $g->jam_rencana?->format('H.i') }}</td><td class="kode">{{ $g->peserta->no_peserta }}</td>
            <td>{{ $g->peserta->santri->nama }}</td><td>{{ $g->peserta->kelas->nama }}</td></tr>@endforeach</tbody>
    </table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
