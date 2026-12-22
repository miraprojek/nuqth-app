@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <table class="grid">
        <thead><tr><th style="width:36mm">Sesi</th>@foreach ($pos as $p)<th><span class="kode">{{ $p->kode }}</span><br><span class="kecil">{{ $p->mapel->nama }}</span></th>@endforeach</tr></thead>
        <tbody>
        @foreach ($slot as $kunci => $daftar)
            @php $m0 = $daftar->first(); $diPos = $daftar->keyBy('ujian_lisan_pos_id'); @endphp
            <tr><td>{{ $m0->tanggal->translatedFormat('D, d M') }} · sesi {{ $m0->sesi_ke }}<br><span class="kecil">{{ $m0->mulai->format('H.i') }}–{{ $m0->selesai->format('H.i') }}</span></td>
                @foreach ($pos as $p)<td class="tengah">{{ ($diPos[$p->id] ?? null)?->kelompok->nama ?? '—' }}</td>@endforeach</tr>
        @endforeach
        </tbody>
    </table>
</div>
@include('dokumen.ujian._akhir')
