@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => 'Rombel '.($kelas?->nama ?? '—')])
    <table class="grid">
        <thead><tr><th style="width:8mm">No</th><th>Nama</th>@foreach ($leger['mapel'] as $m)<th>{{ $m['nama'] }}</th>@endforeach<th style="width:16mm">Rata-rata</th><th style="width:14mm">Peringkat</th></tr></thead>
        <tbody>@foreach ($leger['baris'] as $i => $b)<tr><td class="tengah">{{ $i + 1 }}</td><td>{{ $b['nama'] }}</td>
            @foreach ($leger['mapel'] as $m)@php $v = $b['nilai'][$m['id']] ?? null; @endphp<td class="angka">{{ is_float($v) || is_int($v) ? number_format($v, 0) : ($v ?? '—') }}</td>@endforeach
            <td class="angka">{{ $b['rata'] === null ? '—' : number_format($b['rata'], 1, ',', '.') }}</td><td class="tengah">{{ $b['peringkat'] ?? '—' }}</td></tr>@endforeach</tbody>
    </table>
    <p class="kecil">I = izin · S = sakit · A = alpa</p>
</div>
@include('dokumen.ujian._akhir')
