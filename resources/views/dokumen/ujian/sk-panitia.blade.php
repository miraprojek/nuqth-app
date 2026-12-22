@include('dokumen.ujian._awal', ['draf' => true])
<div class="halaman">
    @include('dokumen._kop-akademik', ['unitNama' => $event->unit?->nama])
    <h1>KEPUTUSAN TENTANG PANITIA {{ mb_strtoupper($event->nama) }}</h1>
    <div class="sub">Nomor: …………… (draf, belum bernomor)</div>
    <p>Menetapkan susunan panitia {{ $event->nama }} yang dilaksanakan pada {{ $event->tanggal_mulai->translatedFormat('d F') }}–{{ $event->tanggal_selesai->translatedFormat('d F Y') }} sebagai berikut:</p>
    <table class="grid">
        <thead><tr><th style="width:8mm">No</th><th>Nama</th><th style="width:40mm">Jabatan</th><th style="width:36mm">Seksi</th></tr></thead>
        <tbody>@foreach ($panitia as $i => $p)<tr><td class="tengah">{{ $i + 1 }}</td><td>{{ $p->pegawai->nama() }}</td><td>{{ $p->jabatan }}</td><td>{{ $p->seksi }}</td></tr>@endforeach</tbody>
    </table>
    <table class="ttd"><tr><td></td><td>Ditetapkan di ……………, ……………<br>Pimpinan,<div class="ruang"></div>(…………………………)</td></tr></table>
</div>
@include('dokumen.ujian._akhir')
