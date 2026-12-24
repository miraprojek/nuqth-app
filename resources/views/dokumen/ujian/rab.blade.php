@php
    use App\Support\Format\AngkaId;
    $rp = fn (int $n): string => AngkaId::nilai($n, 0);
    $isi = [...array_map(fn ($k) => ['Honor '.mb_strtolower($k['label']), $k['volume'].' '.$k['satuan'], $rp($k['tarif']), $rp($k['jumlah'])], array_values($honor['kategori'])),
        ...array_map(fn ($r) => [$r['uraian'], $r['volume'].' '.$r['satuan'], $rp($r['harga']), $rp($r['jumlah'])], array_values($honor['rab_lain']))];
@endphp
@include('dokumen.ujian._awal', ['draf' => true])
<div class="halaman">
    @include('dokumen.ujian._kepala')
    <x-pdf.tabel :kolom="[['No', 9, 'n'], ['Uraian', null], ['Volume', 30, 'u'], ['Harga (Rp)', 28, 'u'], ['Jumlah (Rp)', 30, 'u']]" :total="['Total', $rp($honor['total_rab'])]"
        :baris="array_map(fn ($b, $i) => [$i + 1, ...$b], $isi, array_keys($isi))">
        <x-pdf.ttd :kolom="[['jabatan' => 'Ketua Panitia,'], ['jabatan' => 'Bendahara,']]" />
    </x-pdf.tabel>
</div>
@include('dokumen.ujian._akhir')
