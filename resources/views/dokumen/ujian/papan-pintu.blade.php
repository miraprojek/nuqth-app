@include('dokumen.ujian._awal')
@foreach ($pos as $p)
<div class="halaman" style="text-align:center">
    @include('dokumen._kop-akademik', ['unitNama' => $event->unit?->nama])
    <div class="kode" style="font-size:72pt; font-weight:bold; color:#0B5D4B; margin-top:6mm">{{ $p->kode }}</div>
    <div style="font-size:26pt; font-weight:bold">{{ $p->mapel->nama }}</div>
    @if (! empty($p->template_json['nama']))<div style="font-size:14pt">{{ $p->template_json['nama'] }}</div>@endif
    <div style="font-size:14pt; margin-top:3mm">{{ $p->jk->value === 'L' ? 'Putra' : 'Putri' }}@if ($p->ruang) · {{ $p->ruang->nama }}@endif</div>
    <table class="grid" style="width:70%; margin:6mm auto 0; font-size:11pt">
        <thead><tr><th>Hari · sesi</th><th>Kelompok</th></tr></thead>
        <tbody>@foreach ($majelis[$p->id] ?? [] as $m)<tr><td>{{ $m->tanggal->translatedFormat('D, d M') }} · {{ $m->mulai->format('H.i') }}–{{ $m->selesai->format('H.i') }}</td><td>{{ $m->kelompok->nama }}</td></tr>@endforeach</tbody>
    </table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
