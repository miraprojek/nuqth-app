{{-- Leger nilai CBT, A4 lanskap (docs/STANDAR-PDF.md). KKM ditulis di kepala kolom supaya ikut berulang di setiap halaman. --}}
@extends('dokumen._layout-dokumen')
@php
    use Illuminate\Support\HtmlString;
    $n = \App\Support\Cbt\SkorCbt::tampil(...);
    $lebar = min(16, 150 / max(1, count($leger['kolom'])));
    $kolom = [['No', 8, 'n'], ['NIS', 20], ['Nama', null],
        ...array_map(fn (array $k): array => [new HtmlString(e($k['kode']).'<br><span class="kkm">'.e($k['kkm']).'</span>'), $lebar, 'n'], $leger['kolom']), ['Jumlah', 16, 'n'], ['Rata', 14, 'n']];
    $baris = array_map(fn (array $b, int $i): array => [$i + 1, $b['nis'], $b['nama'],
        ...array_map(function (array $k) use ($b, $n): string|HtmlString {
            $v = $b['nilai'][$k['id']];

            return $v !== null && $v < $k['kkm'] ? new HtmlString('<span class="merah">'.e($n($v)).'✗</span>') : $n($v);
        }, $leger['kolom']), $n($b['jumlah']), new HtmlString('<strong>'.e($n($b['rata'])).'</strong>')], $leger['baris'], array_keys($leger['baris']));
@endphp
@section('judul-berkas', 'Leger CBT')
@section('gaya') <style>table.nilai { font-size: 7.4pt; } table.nilai th, table.nilai td { padding: 2.6px 2px; } table.nilai th { font-size: {{ $lebar < 10 ? 5.4 : 6.8 }}pt; line-height: 1.15; } .kkm { font-weight: normal; font-size: 6pt; }</style> @endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">LEGER NILAI CBT</div>
    <div class="subjudul">Kelas {{ $leger['kelas']->nama }} · {{ $leger['konteks'] }}</div>
    <x-pdf.tabel :kolom="$kolom" :baris="$baris" :penuh="271">
        <p class="kecil">Keterangan: @foreach ($leger['kolom'] as $k)<strong>{{ $k['kode'] }}</strong> = {{ $k['judul'] }}{{ $loop->last ? '. ' : '; ' }}@endforeach Angka di bawah kode = KKM. ✗ = belum tuntas. Dicetak {{ now()->translatedFormat('j F Y H.i') }}.</p>
    </x-pdf.tabel>
@endsection
