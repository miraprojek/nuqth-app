@include('dokumen.ujian._awal')
@foreach ($ruang as $r)
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $r['rs']->ruang->nama.' · '.$r['rs']->tanggal->translatedFormat('l, d M').' · sesi '.$r['rs']->sesi_ke])
    <p class="kecil">{{ $r['jadwal'] }} · {{ $r['rs']->mulai->format('H.i') }}–{{ $r['rs']->selesai->format('H.i') }}</p>
    <table class="grid">
        <thead><tr><th style="width:10mm">Kursi</th><th style="width:32mm">No. peserta</th><th>Nama</th><th style="width:24mm">Rombel</th><th style="width:36mm">Tanda tangan</th></tr></thead>
        <tbody>@foreach ($r['peserta'] as $i => $p)<tr><td class="tengah">{{ $p['kursi'] }}</td><td class="kode">{{ $p['no'] }}</td><td>{{ $p['nama'] }}</td><td>{{ $p['kelas'] }}</td>
            <td class="isi">{{ $i + 1 }}.</td></tr>@endforeach</tbody>
    </table>
    <table class="ttd"><tr><td></td><td>Pengawas,<div class="ruang"></div>{{ $r['pengawas'] ?: '(…………………………)' }}</td></tr></table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
