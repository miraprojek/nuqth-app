{{--
    I'dad Tadris (mapel kepesantrenan TMI), Tahap 12B D-141, di atas kerangka resmi. dompdf tidak mengenal bidi: kolom label Arab
    diletakkan paling kanan (kolom pertama secara logis) dan teks Arab dibentuk lewat ArabPdf (D-057).
--}}
@extends('dokumen._layout-dokumen')
@php
    use App\Support\Dokumen\ArabPdf;
    $baris = [['الموضوع', 'Topik', [$rencana->judul]], ['المادة', 'Butir silabus', $rencana->butir->pluck('materi')->all()]];
    foreach ($rencana->jenis->bagian() as $kunci => [$label, $arab]) {
        if (filled($rencana->isi[$kunci] ?? null)) {
            $baris[] = [$arab, $label, [$rencana->isi[$kunci]]];
        }
    }
    // Baris terakhir yang pendek menempel pada tanda tangan supaya tidak ada halaman yang hanya berisi tanda tangan.
    $akhir = mb_strlen(implode('', end($baris)[2])) <= 700 ? [array_pop($baris)] : [];
@endphp
@section('judul-berkas', 'I\'dad Tadris '.$mapel->nama.' '.$rencana->kelas->nama)
@section('gaya')
<style>
    table.idad { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9pt; line-height: 1.3; }
    table.idad td { width: 79%; border: .6pt solid #CBD5D1; padding: 1.2mm 2mm; vertical-align: top; }
    table.idad .ar-kecil { font-size: 13pt; line-height: .95; }
    table.idad td.bagian { width: 21%; background: #EBF3F0; text-align: right; color: #0B5D4B; }
    .utuh > table.idad { margin-top: -.6pt; }
</style>
@endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">I'DAD TADRIS</div>
    <div class="judul-arab" style="margin-bottom: 1.5mm">{{ ArabPdf::tampil('إعداد التدريس') }}</div>
    @include('dokumen._rencana-identitas')
    @foreach ([$baris, $akhir] as $ke => $isi)
        @if ($ke === 1)<div class="utuh">@endif
        @if ($isi !== [])
            <table class="idad">
                @foreach ($isi as [$arab, $label, $teks])
                    <tr>
                        <td>@foreach ($teks as $t)@include('dokumen._teks-campuran', ['teks' => $t])@endforeach</td>
                        <td class="bagian"><span class="ar-kecil">{{ ArabPdf::tampil($arab) }}</span><div class="kecil">{{ $label }}</div></td>
                    </tr>
                @endforeach
            </table>
        @endif
    @endforeach
    @include('dokumen._rencana-ttd')
    </div>
@endsection
