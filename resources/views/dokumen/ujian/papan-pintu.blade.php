@include('dokumen.ujian._awal')
@forelse ($pos as $p)
<div class="halaman tengah">
    @include('dokumen.ujian._kop')
    <div class="kode" style="font-size: 80pt; font-weight: bold; color: #0B5D4B; line-height: .95">{{ $p->kode }}</div>
    <div style="font-size: 26pt; font-weight: bold; line-height: 1.15">{{ $p->mapel->nama }}</div>
    @if (! empty($p->template_json['nama']))<div style="font-size: 13pt; color: #5A6863">{{ $p->template_json['nama'] }}</div>@endif
    <div style="font-size: 14pt; margin: 2mm 0 5mm">{{ $p->jk->value === 'L' ? 'Putra' : 'Putri' }}@if ($p->ruang) · {{ $p->ruang->nama }}@endif</div>
    <div style="width: 190mm; margin: 0 auto; text-align: left">
        <x-pdf.tabel :penuh="190" :kolom="[['Hari · sesi', 95, 'n'], ['Kelompok', null, 'n']]"
            :baris="($majelis[$p->id] ?? collect())->map(fn ($m) => [$m->tanggal->translatedFormat('l, d M').' · '.$m->mulai->format('H.i').'–'.$m->selesai->format('H.i'), $m->kelompok->nama])->values()->all()" />
    </div>
</div>
@empty
@include('dokumen.ujian._kosong')
@endforelse
@include('dokumen.ujian._akhir')
