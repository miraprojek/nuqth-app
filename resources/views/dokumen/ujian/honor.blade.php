@php $rp = fn (int $n): string => number_format($n, 0, ',', '.'); @endphp
@include('dokumen.ujian._awal')
<div class="halaman">
    @include('dokumen.ujian._kepala', ['tambahan' => 'estimasi bruto, belum dipotong pajak'])
    <table class="grid">
        <thead><tr><th style="width:8mm">No</th><th>Nama</th><th>Rincian</th><th style="width:28mm">Jumlah (Rp)</th></tr></thead>
        <tbody>@foreach ($honor['baris'] as $i => $b)<tr><td class="tengah">{{ $i + 1 }}</td><td>{{ $b['nama'] }}</td>
            <td class="kecil">{{ collect($b['rincian'])->map(fn ($n, $k) => $n.' '.\App\Queries\Ujian\EstimasiHonor::TARIF[$k][1].' '.mb_strtolower(\App\Queries\Ujian\EstimasiHonor::TARIF[$k][0]))->implode(' · ') }}</td>
            <td class="angka">{{ $rp($b['jumlah']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><th colspan="3" style="text-align:right">Total</th><td class="angka"><strong>{{ $rp($honor['total_honor']) }}</strong></td></tr></tfoot>
    </table>
    <p class="kecil">Bukan dokumen pembayaran. Pajak, kuitansi, dan jurnal diproses di modul Keuangan.</p>
</div>
@include('dokumen.ujian._akhir')
