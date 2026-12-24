@php
    use App\Support\Format\AngkaId;
    use App\Support\Lisan\NilaiLisan;
@endphp
@include('dokumen.ujian._awal')
@forelse ($majelis as $m)
@php $predikat = $m->pos->template_json['predikat'] ?? []; @endphp
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => $m->pos->kode.' '.$m->pos->mapel->nama.' · '.$m->kelompok->nama])
    <x-pdf.tabel :kolom="[['Urut', 12, 'n'], ['No. peserta', 36, 'kode'], ['Nama', null], ['Kehadiran', 22, 'n'], ['Skala', 15, 'n'], ['Nilai', 14, 'n'], ['Predikat', 26, 'n']]"
        :baris="$m->giliran->map(fn ($g) => [$g->nomor, $g->peserta->no_peserta, $g->peserta->santri->nama, $g->kehadiran?->getLabel() ?? '–',
            AngkaId::nilai($g->nilai_skala === null ? null : (float) $g->nilai_skala, 1).($g->koreksi_ketua !== null ? '*' : ''), AngkaId::nilai($g->nilai === null ? null : (float) $g->nilai, 0),
            NilaiLisan::predikat($g->nilai === null ? null : (float) $g->nilai / 10, $predikat) ?? '–'])->all()">
        <p class="kecil">* dikoreksi ketua penguji · {{ $m->final_pada ? 'Final '.$m->final_pada->translatedFormat('d F Y H.i') : 'Belum final' }}</p>
        <x-pdf.ttd :kolom="[null, ['jabatan' => 'Ketua Penguji,']]" />
    </x-pdf.tabel>
</div>
@empty
@include('dokumen.ujian._kosong')
@endforelse
@include('dokumen.ujian._akhir')
