@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <table class="grid">
        <thead><tr><th style="width:40mm">Tugas</th><th style="width:30mm">Hari</th><th>Petugas</th></tr></thead>
        <tbody>
        @foreach ($tugas as $t)
            @foreach ($t->kebutuhan as $tgl => $n)
                <tr>@if ($loop->first)<td rowspan="{{ count($t->kebutuhan) }}">{{ $t->nama }}</td>@endif
                    <td>{{ \Illuminate\Support\Carbon::parse($tgl)->translatedFormat('D, d M') }} ({{ $n }})</td>
                    <td>{{ $t->petugas->filter(fn ($p) => $p->tanggal->toDateString() === $tgl)->map(fn ($p) => $p->pegawai?->nama() ?? $p->santri?->nama ?? $p->nama_lain)->implode(', ') ?: '—' }}</td></tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</div>
@include('dokumen.ujian._akhir')
