@include('dokumen.ujian._awal', ['draf' => true])
@foreach ($orang as $o)
<div class="halaman">
    @include('dokumen._kop-akademik', ['unitNama' => $event->unit?->nama])
    <h1>SURAT TUGAS</h1>
    <div class="sub">Nomor: …………… (draf, belum bernomor)</div>
    <p>Yang bertanda tangan di bawah ini menugaskan:</p>
    <table class="data"><tr><td class="l">Nama</td><td><strong>{{ $o['nama'] }}</strong></td></tr></table>
    <p>untuk melaksanakan tugas pada {{ $event->nama }} sebagai berikut:</p>
    <ol>@foreach ($o['tugas'] as $t)<li>{{ $t }}</li>@endforeach</ol>
    <p>Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.</p>
    <table class="ttd"><tr><td></td><td>……………, ……………<br>Pimpinan,<div class="ruang"></div>(…………………………)</td></tr></table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
