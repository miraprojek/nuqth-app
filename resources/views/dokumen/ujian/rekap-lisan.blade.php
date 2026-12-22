@include('dokumen.ujian._awal')
@foreach ($majelis as $m)
@php $predikat = $m->pos->template_json['predikat'] ?? []; @endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $m->pos->kode.' '.$m->pos->mapel->nama.' · '.$m->kelompok->nama])
    <table class="grid">
        <thead><tr><th style="width:10mm">Urut</th><th style="width:32mm">No. peserta</th><th>Nama</th><th style="width:20mm">Kehadiran</th><th style="width:16mm">Skala</th><th style="width:14mm">Nilai</th><th style="width:22mm">Predikat</th></tr></thead>
        <tbody>@foreach ($m->giliran as $g)<tr><td class="tengah">{{ $g->nomor }}</td><td class="kode">{{ $g->peserta->no_peserta }}</td><td>{{ $g->peserta->santri->nama }}</td>
            <td>{{ $g->kehadiran?->getLabel() ?? '—' }}</td><td class="angka">{{ $g->nilai_skala === null ? '—' : number_format((float) $g->nilai_skala, 1, ',', '.') }}{{ $g->koreksi_ketua !== null ? '*' : '' }}</td>
            <td class="angka">{{ $g->nilai === null ? '—' : number_format((float) $g->nilai, 0) }}</td>
            <td>{{ \App\Support\Lisan\NilaiLisan::predikat($g->nilai === null ? null : (float) $g->nilai / 10, $predikat) ?? '—' }}</td></tr>@endforeach</tbody>
    </table>
    <p class="kecil">* dikoreksi ketua penguji · {{ $m->final_pada ? 'Final '.$m->final_pada->translatedFormat('d F Y H.i') : 'Belum final' }}</p>
    <table class="ttd"><tr><td></td><td>Ketua penguji,<div class="ruang"></div>(…………………………)</td></tr></table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
