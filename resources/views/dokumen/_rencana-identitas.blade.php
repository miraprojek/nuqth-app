{{-- Identitas bersama RPP & I'dad Tadris (Tahap 12B). --}}
@if ($rencana->status !== \App\Enums\StatusRencanaAjar::Disetujui)<div class="draf">{{ $rencana->status === \App\Enums\StatusRencanaAjar::Diajukan ? 'DIAJUKAN' : 'DRAF' }}</div>@endif
<table class="data">
    <tr><td class="l">Mata pelajaran</td><td>{{ $mapel->nama }}</td><td class="l">Rombel</td><td>{{ $rencana->kelas->nama }}</td></tr>
    <tr><td class="l">Tahun ajaran</td><td>{{ $tahunAjaran }}</td><td class="l">Semester</td><td>{{ $rencana->semester->value }} ({{ $rencana->semester->getLabel() }})</td></tr>
    <tr><td class="l">Jumlah pertemuan</td><td>{{ $rencana->jumlah_pertemuan }}</td><td class="l">{{ istilah('ustadz') }}</td><td>{{ $rencana->penyusun?->nama() ?? '—' }}</td></tr>
</table>
