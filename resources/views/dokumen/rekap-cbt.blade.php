{{-- Rekap nilai CBT, satu rombel mulai di halaman baru (docs/STANDAR-PDF.md). --}}
@extends('dokumen._layout-dokumen')
@php
    use Illuminate\Support\HtmlString;
    $n = \App\Support\Cbt\SkorCbt::tampil(...);
    $kolom = [['No', 9, 'n'], [$ujian->event ? 'No. peserta' : 'NIS', 30, 'kode'], ['Nama', null], ['Sesi', 11, 'n'], ['Objektif', 18, 'n'], ['Uraian', 18, 'n'], ['Nilai', 16, 'n'], ['Keterangan', 32]];
    $ket = function (array $b) use ($rekap): string|HtmlString {
        if ($b['menunggu'] || $b['nilai'] === null) {
            return $b['menunggu'] ? 'Menunggu koreksi' : (string) $b['status'];
        }

        return new HtmlString($b['nilai'] >= $rekap['kkm'] ? '<span class="tuntas">✓ Tuntas</span>' : '<span class="merah">✗ Belum tuntas</span>');
    };
@endphp
@section('judul-berkas', 'Rekap Nilai CBT')
@section('isi')
@foreach ($rekap['rombel'] as $r)
    <div class="halaman">
        @include('dokumen._kop-resmi')
        <div class="judul">REKAP NILAI CBT</div>
        <div class="subjudul">{{ $ujian->judul }} · {{ $ujian->mapel->nama }} · Kelas {{ $r['kelas'] }}@if ($ujian->event) · {{ $ujian->event->nama }}@endif · KKM {{ $rekap['kkm'] }}</div>
        <x-pdf.tabel :kolom="$kolom" :baris="array_map(fn (array $b, int $i): array => [
            $i + 1, $ujian->event ? $b['nomor'] : $b['nis'], $b['nama'], $b['sesi'], $n($b['objektif']), $n($b['esai']), new HtmlString('<strong>'.e($n($b['nilai'])).'</strong>'), $ket($b),
        ], $r['baris'], array_keys($r['baris']))">
            <p class="kecil">Dinilai {{ $r['dinilai'] }} dari {{ count($r['baris']) }} peserta · Rata-rata {{ $n($r['rata']) }} · Tertinggi {{ $n($r['tertinggi']) }} · Terendah {{ $n($r['terendah']) }} · Tuntas {{ $r['tuntas'] }}. Dicetak {{ now()->translatedFormat('j F Y H.i') }}.</p>
        </x-pdf.tabel>
    </div>
@endforeach
@endsection
