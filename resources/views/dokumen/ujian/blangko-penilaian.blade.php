@include('dokumen.ujian._awal')
@foreach ($majelis as $m)
@php $t = $m->pos->template_json; @endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $m->pos->kode.' '.$m->pos->mapel->nama.' · '.$m->kelompok->nama.' · '.$m->tanggal->translatedFormat('D, d M')])
    <p class="kecil">Skala {{ $t['skala_min'] }}–{{ $t['skala_maks'] }} (boleh satu desimal) · nilai akhir = rata-rata aspek × 10</p>
    <table class="grid">
        <thead><tr><th style="width:10mm">Urut</th><th>Nama</th>
            @foreach ($t['aspek'] as $a)<th>{{ $a['nama'] }}@if (! empty($a['nama_arab']))<br>{!! \App\Support\Dokumen\ArabPdf::tampil($a['nama_arab'], 30) !!}@endif</th>@endforeach
            <th style="width:18mm">Rata-rata</th><th style="width:30mm">Catatan</th></tr></thead>
        <tbody>@foreach ($m->giliran as $g)<tr><td class="tengah">{{ $g->nomor }}</td><td>{{ $g->peserta->santri->nama }}</td>@foreach ($t['aspek'] as $a)<td class="isi"></td>@endforeach<td></td><td></td></tr>@endforeach</tbody>
    </table>
    <table class="ttd"><tr><td></td><td>Penguji,<div class="ruang"></div>(…………………………)</td></tr></table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
