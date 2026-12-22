@php $kolom = $perHalaman === 2 ? 1 : 2; $tinggi = ['2' => '125mm', '4' => '125mm', '8' => '62mm'][(string) $perHalaman]; @endphp
@include('dokumen.ujian._awal')
@foreach ($peserta->chunk($perHalaman) as $halaman)
<div class="halaman">
    <table style="width:100%; border-collapse:separate; border-spacing:2mm">
    @foreach ($halaman->chunk($kolom) as $baris)
        <tr>
        @foreach ($baris as $p)
            <td class="kotak" style="width:{{ $kolom === 1 ? '100%' : '50%' }}; height:{{ $tinggi }}; vertical-align:top">
                <div class="kecil">{{ $event->nama }} · KARTU GILIRAN LISAN</div>
                <div style="font-size:11pt; font-weight:bold">{{ $p->santri->nama }}</div>
                <div><span class="kode">{{ $p->no_peserta }}</span> · {{ $p->kelas->nama }}</div>
                <table class="grid" style="margin-top:2mm; font-size:{{ $perHalaman === 8 ? '7pt' : '8pt' }}">
                    <thead><tr><th>Hari</th><th>Pos</th><th>Mata uji</th><th>Urut</th></tr></thead>
                    <tbody>@foreach ($giliran[$p->id] ?? [] as $g)<tr><td>{{ $g->majelis->tanggal->translatedFormat('D d/m') }} {{ ($g->jam_rencana ?? $g->majelis->mulai)->format('H.i') }}</td>
                        <td class="kode">{{ $g->majelis->pos->kode }}</td><td>{{ $g->majelis->pos->mapel->nama }}</td><td class="tengah">{{ $g->nomor }}</td></tr>@endforeach</tbody>
                </table>
            </td>
        @endforeach
        </tr>
    @endforeach
    </table>
</div>
@endforeach
@include('dokumen.ujian._akhir')
