@include('dokumen.ujian._awal', ['draf' => true])
@forelse ($orang as $o)
<div class="halaman">
    @include('dokumen._kop-resmi')
    <div class="judul">SURAT TUGAS</div>
    <div class="subjudul">Nomor: …………… (draf, belum bernomor)</div>
    <p class="paragraf">Yang bertanda tangan di bawah ini menugaskan <strong>{{ $o['nama'] }}</strong> untuk melaksanakan tugas pada {{ $event->nama }} sebagai berikut:</p>
    <x-pdf.tabel :kolom="[['No', 10, 'n'], ['Tugas', null]]" :baris="array_map(fn ($t, $i) => [$i + 1, $t], $o['tugas'], array_keys($o['tugas']))">
        <p class="paragraf">Demikian surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab.</p>
        <x-pdf.ttd :kolom="[null, ['atas' => '……………, ……………', 'jabatan' => 'Pimpinan,']]" />
    </x-pdf.tabel>
</div>
@empty
@include('dokumen.ujian._kosong', ['pesan' => 'Belum ada petugas pada event ini.'])
@endforelse
@include('dokumen.ujian._akhir')
