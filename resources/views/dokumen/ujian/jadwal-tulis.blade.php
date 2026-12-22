@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <table class="grid">
        <thead><tr><th style="width:30mm">Hari</th><th style="width:22mm">Jam</th><th>Mata pelajaran</th><th style="width:14mm">Tingkat</th><th>Rombel</th></tr></thead>
        <tbody>
        @foreach ($jadwal as $tgl => $daftar)
            @foreach ($daftar as $j)
                <tr>@if ($loop->first)<td rowspan="{{ $daftar->count() }}">{{ \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('l, d M') }}</td>@endif
                    <td class="tengah">{{ $j->mulai->format('H.i') }}–{{ $j->selesai->format('H.i') }}</td><td>{{ $j->mapel->nama }}</td>
                    <td class="tengah">{{ $j->tingkat }}</td><td>{{ $j->kelas->map(fn ($k) => $k->kelasModel?->nama)->filter()->implode(', ') }}</td></tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</div>
@include('dokumen.ujian._akhir')
