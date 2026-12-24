@php
    use App\Support\Format\AngkaId;
    $nilai = fn ($v) => is_float($v) || is_int($v) ? AngkaId::nilai((float) $v, 0) : ($v ?? '–');
    $n = count($leger['mapel']);
@endphp
@include('dokumen.ujian._awal')
<style>
    table.nilai th { font-size: {{ $n > 12 ? 5.6 : ($n > 8 ? 6.6 : 8) }}pt; word-wrap: break-word; }
    @if ($n > 12) table.nilai th, table.nilai td { padding: 3px 2px; } table.nilai td { font-size: 7.4pt; } @endif
</style>
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => 'Rombel '.($kelas?->nama ?? '–')])
    <x-pdf.tabel :penuh="271" :kolom="[['No', 9, 'n'], ['Nama', $n > 12 ? 46 : 62], ...array_map(fn ($m) => [$m['nama'], null, 'n'], array_values($leger['mapel'])), ['Rata-rata', 17, 'n'], ['Peringkat', 22, 'n']]"
        :baris="array_map(fn ($b, $i) => [$i + 1, $b['nama'], ...array_map(fn ($m) => $nilai($b['nilai'][$m['id']] ?? null), array_values($leger['mapel'])), AngkaId::nilai($b['rata'], 1), $b['peringkat'] ?? '–'], $leger['baris'], array_keys($leger['baris']))">
        <p class="kecil">I = izin · S = sakit · A = alpa</p>
    </x-pdf.tabel>
</div>
@include('dokumen.ujian._akhir')
