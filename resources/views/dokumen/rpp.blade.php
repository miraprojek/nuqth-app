{{-- RPP Kurikulum Merdeka (mapel umum & kejuruan), Tahap 12B D-141, di atas kerangka resmi. --}}
@extends('dokumen._layout-dokumen')
@php
    $bagian = array_filter(array_map(fn (array $b): string => $b[0], $rencana->jenis->bagian()), fn (string $kunci): bool => filled($rencana->isi[$kunci] ?? null), ARRAY_FILTER_USE_KEY);
    // Bagian penutup yang pendek menempel pada tanda tangan supaya tidak ada halaman yang hanya berisi tanda tangan.
    $akhir = array_key_last($bagian);
    $ikat = $akhir !== null && mb_strlen((string) $rencana->isi[$akhir]) <= 700;
@endphp
@section('judul-berkas', 'RPP '.$mapel->nama.' '.$rencana->kelas->nama)
@section('gaya') <style>.bar { page-break-after: avoid; } .teks-isi { font-size: 9pt; line-height: 1.35; padding: 0 1mm; } table.nilai td { line-height: 1.25; }</style> @endsection
@section('isi')
    @include('dokumen._kop-resmi')
    <div class="judul">RENCANA PELAKSANAAN PEMBELAJARAN (RPP)</div>
    <div class="subjudul">{{ $rencana->judul }}</div>
    @include('dokumen._rencana-identitas')
    <div class="bar">Capaian pembelajaran / materi pokok</div>
    <table class="nilai">
        @foreach ($rencana->butir as $i => $b)
            <tr><td class="n" style="width: 8mm">{{ $i + 1 }}</td><td>@include('dokumen._teks-campuran', ['teks' => $b->materi])@if ($b->cabang_ilmu)<div class="kecil">{{ $b->cabang_ilmu }}</div>@endif</td></tr>
        @endforeach
    </table>
    @foreach ($bagian as $kunci => $label)
        @if ($ikat && $kunci === $akhir)<div class="utuh">@endif
        <div class="bar">{{ $label }}</div>
        <div class="teks-isi">@include('dokumen._teks-campuran', ['teks' => $rencana->isi[$kunci]])</div>
    @endforeach
    @include('dokumen._rencana-ttd')
    @if ($ikat)</div>@endif
@endsection
