@include('dokumen.ujian._awal', ['draf' => true])
<div class="halaman">
    @include('dokumen.ujian._kop')
    <div class="judul">KEPUTUSAN TENTANG PANITIA {{ mb_strtoupper($event->nama) }}</div>
    <div class="subjudul">Nomor: …………… (draf, belum bernomor)</div>
    <p class="paragraf">Menetapkan susunan panitia {{ $event->nama }} yang dilaksanakan pada {{ $event->tanggal_mulai->translatedFormat('d F') }}–{{ $event->tanggal_selesai->translatedFormat('d F Y') }} sebagai berikut:</p>
    <x-pdf.tabel :kolom="[['No', 10, 'n'], ['Nama', null], ['Jabatan', 44], ['Seksi', 40]]" kosong="Panitia belum disusun."
        :baris="$panitia->values()->map(fn ($p, $i) => [$i + 1, $p->pegawai->nama(), $p->jabatan, $p->seksi])->all()">
        <x-pdf.ttd :kolom="[null, ['atas' => 'Ditetapkan di ……………, ……………', 'jabatan' => 'Pimpinan,']]" />
    </x-pdf.tabel>
</div>
@include('dokumen.ujian._akhir')
