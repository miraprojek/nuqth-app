<html>
<head>
    <meta charset="utf-8">
    <title>Bukti Selesai Ujian</title>
    @include('dokumen._gaya-akademik')
</head>
<body>
@include('dokumen._kop-akademik')
<h1>BUKTI SELESAI UJIAN</h1>
<div class="sub">{{ $ujian->event->nama ?? $ujian->judul }}</div>
<table class="data">
    <tr><td class="l">Nama</td><td>: <strong>{{ $p->santri->nama }}</strong></td></tr>
    <tr><td class="l">{{ $p->pesertaEvent ? 'No. peserta' : 'NIS' }}</td><td>: {{ $p->pesertaEvent->no_peserta ?? $p->santri->nis }}</td></tr>
    <tr><td class="l">Kelas · ruang</td><td>: {{ $p->kelas->nama }} · {{ $p->ruang->nama ?? '—' }}</td></tr>
    <tr><td class="l">Ujian</td><td>: {{ $ujian->judul }}</td></tr>
    <tr><td class="l">Mata pelajaran</td><td>: {{ $ujian->mapel->nama }}</td></tr>
    <tr><td class="l">Mulai</td><td>: {{ $p->mulai_pada?->translatedFormat('l, d F Y H.i') }}</td></tr>
    <tr><td class="l">Dikumpulkan</td><td>: {{ $p->selesai_pada?->translatedFormat('l, d F Y H.i') }}</td></tr>
    <tr><td class="l">Terjawab</td><td>: {{ $p->jumlah_terjawab }} dari {{ count($p->urutan_soal_json ?? []) }} soal</td></tr>
    <tr><td class="l">Status</td><td>: {{ $p->status->getLabel() }}</td></tr>
    @if ($ujian->tampilkan_nilai && $p->nilai !== null)
        <tr><td class="l">Nilai</td><td>: <strong>{{ \App\Support\Cbt\SkorCbt::tampil($p->nilai) }}</strong></td></tr>
    @endif
</table>
<p class="kecil" style="margin-top:6mm">Dicetak {{ now()->translatedFormat('d F Y H.i') }}. Bukti ini hanya menyatakan jawaban sudah diterima; nilai resmi mengikuti rapor.</p>
</body>
</html>
