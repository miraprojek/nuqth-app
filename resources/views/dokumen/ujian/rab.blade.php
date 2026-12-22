@php $rp = fn (int $n): string => number_format($n, 0, ',', '.'); @endphp
@include('dokumen.ujian._awal', ['draf' => true])
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <table class="grid">
        <thead><tr><th style="width:8mm">No</th><th>Uraian</th><th style="width:26mm">Volume</th><th style="width:26mm">Harga (Rp)</th><th style="width:28mm">Jumlah (Rp)</th></tr></thead>
        <tbody>
        @php $no = 0; @endphp
        @foreach ($honor['kategori'] as $k)<tr><td class="tengah">{{ ++$no }}</td><td>Honor {{ mb_strtolower($k['label']) }}</td><td class="angka">{{ $k['volume'] }} {{ $k['satuan'] }}</td><td class="angka">{{ $rp($k['tarif']) }}</td><td class="angka">{{ $rp($k['jumlah']) }}</td></tr>@endforeach
        @foreach ($honor['rab_lain'] as $r)<tr><td class="tengah">{{ ++$no }}</td><td>{{ $r['uraian'] }}</td><td class="angka">{{ $r['volume'] }} {{ $r['satuan'] }}</td><td class="angka">{{ $rp($r['harga']) }}</td><td class="angka">{{ $rp($r['jumlah']) }}</td></tr>@endforeach
        </tbody>
        <tfoot><tr><th colspan="4" style="text-align:right">Total</th><td class="angka"><strong>{{ $rp($honor['total_rab']) }}</strong></td></tr></tfoot>
    </table>
    <table class="ttd"><tr><td>Ketua panitia,<div class="ruang"></div>(…………………………)</td><td>Bendahara,<div class="ruang"></div>(…………………………)</td></tr></table>
</div>
@include('dokumen.ujian._akhir')
