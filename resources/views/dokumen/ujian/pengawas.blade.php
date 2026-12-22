@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <table class="grid">
        <thead><tr><th style="width:34mm">Hari · sesi</th><th style="width:40mm">Ruang</th><th>Pengawas</th></tr></thead>
        <tbody>
        @foreach ($tugas as $kunci => $daftar)
            @php [$tgl, $sesi] = explode('|', $kunci); @endphp
            @foreach ($daftar->groupBy(fn ($p) => $p->ruangSesi?->ruang->nama ?? 'Cadangan') as $ruang => $orang)
                <tr>@if ($loop->first)<td rowspan="{{ $loop->count }}">{{ \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('D, d M') }} · sesi {{ $sesi }}</td>@endif
                    <td>{{ $ruang }}</td><td>{{ $orang->map(fn ($p) => $p->pegawai->nama())->implode(', ') }}</td></tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</div>
@include('dokumen.ujian._akhir')
