@include('dokumen.ujian._awal')
@forelse ($majelis as $m)
@php
    $t = $m->pos->template_json;
    $judulAspek = fn ($a) => new \Illuminate\Support\HtmlString(e($a['nama']).(empty($a['nama_arab']) ? '' : '<br><span class="ar-kecil">'.\App\Support\Dokumen\ArabPdf::tampil($a['nama_arab'], 30).'</span>'));
    $kolom = [['Urut', 11, 'n'], ['Nama', 62], ...array_map(fn ($a) => [$judulAspek($a), null], $t['aspek']), ['Rata-rata', 20], ['Catatan', 40]];
@endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $m->pos->kode.' '.$m->pos->mapel->nama.' · '.$m->kelompok->nama.' · '.$m->tanggal->translatedFormat('D, d M')])
    <p class="kecil ket">Skala {{ $t['skala_min'] }}–{{ $t['skala_maks'] }} (boleh satu desimal) · nilai akhir = rata-rata aspek × 10</p>
    <x-pdf.tabel :penuh="271" :kolom="$kolom" :tinggi="7" :baris="$m->giliran->map(fn ($g) => [$g->nomor, $g->peserta->santri->nama, ...array_fill(0, count($t['aspek']) + 2, '')])->all()">
        <x-pdf.ttd :kolom="[null, ['jabatan' => 'Penguji,']]" />
    </x-pdf.tabel>
</div>
@empty
@include('dokumen.ujian._kosong')
@endforelse
@include('dokumen.ujian._akhir')
