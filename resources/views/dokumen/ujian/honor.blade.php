@php
    use App\Queries\Ujian\EstimasiHonor;
    use App\Support\Format\AngkaId;
    $rincian = fn (array $r): string => collect($r)->map(fn ($n, $k) => $n.' '.EstimasiHonor::TARIF[$k][1].' '.mb_strtolower(EstimasiHonor::TARIF[$k][0]))->implode(' · ');
@endphp
@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => 'estimasi bruto, belum dipotong pajak'])
    <x-pdf.tabel :kolom="[['No', 9, 'n'], ['Nama', 58], ['Rincian', null], ['Jumlah (Rp)', 28, 'u']]" :total="['Total', AngkaId::nilai($honor['total_honor'], 0)]"
        :baris="array_map(fn ($b, $i) => [$i + 1, $b['nama'], $rincian($b['rincian']), AngkaId::nilai($b['jumlah'], 0)], $honor['baris'], array_keys($honor['baris']))">
        <p class="kecil">Bukan dokumen pembayaran. Pajak, kuitansi, dan jurnal diproses di modul Keuangan.</p>
    </x-pdf.tabel>
</div>
@include('dokumen.ujian._akhir')
