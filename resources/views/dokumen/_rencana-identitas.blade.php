{{-- Identitas bersama RPP & I'dad Tadris (Tahap 12B). --}}
@if ($rencana->status !== \App\Enums\StatusRencanaAjar::Disetujui)<div class="draf">{{ $rencana->status === \App\Enums\StatusRencanaAjar::Diajukan ? 'DIAJUKAN' : 'DRAF' }}</div>@endif
<x-pdf.identitas :kiri="[['Mata pelajaran', $mapel->nama], ['Tahun ajaran', $tahunAjaran], ['Jumlah pertemuan', $rencana->jumlah_pertemuan]]"
    :kanan="[['Rombel', $rencana->kelas->nama], ['Semester', $rencana->semester->value.' ('.$rencana->semester->getLabel().')'], [istilah('ustadz'), $rencana->penyusun?->nama()]]" />
