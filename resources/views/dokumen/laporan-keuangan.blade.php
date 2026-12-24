{{-- Laporan keuangan ISAK 35. Isinya partial yang sama dengan layar (keuangan.laporan); di sini hanya gaya cetaknya. --}}
@extends('dokumen._layout-dokumen')
@section('judul-berkas', $judul)
@section('gaya')
<style>
    .nq-lap-tabel { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
    .nq-lap-tabel th { background: #0B5D4B; color: #FFFFFF; text-align: left; padding: 3px 5px; border: .6pt solid #CBD5D1; line-height: 1.1; }
    .nq-lap-tabel td { padding: 2.6px 5px; border-bottom: .6pt solid #CBD5D1; vertical-align: top; line-height: 1.15; }
    .nq-lap-tabel tr { page-break-inside: avoid; }
    .nq-lap-tabel .nq-lap-n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .nq-lap-kelompok td { font-weight: bold; background: #EBF3F0; color: #0B5D4B; }
    .nq-lap-total td { font-weight: bold; background: #EBF3F0; border-top: 1pt solid #0B5D4B; }
    .nq-lap-indent { padding-left: 5mm !important; }
    .nq-lap-kode { font-family: "JetBrains Mono", monospace; color: #5A6863; font-size: 7.5pt; }
    .nq-lap-cek { margin: 2mm 0 0; font-size: 8pt; page-break-before: avoid; }
    .nq-lencana { font-weight: bold; } .nq-lencana-simbol { margin-right: 1mm; }
    .nq-l-biru .nq-lencana-simbol { display: none; } /* ⓘ tidak ada di DejaVu Sans */
    .nq-l-hijau { color: #166534; } .nq-l-merah { color: #B91C1C; } .nq-l-biru { color: #1E40AF; }
    .kaki-laporan { position: fixed; bottom: -3.2mm; left: 0; right: 0; font-size: 6.4pt; line-height: 1; color: #5A6863; }
</style>
@endsection
@section('isi')
    <div class="kaki-laporan">Dicetak {{ now()->translatedFormat('j F Y H.i') }} dari NUQTH APP. Angka dihitung langsung dari jurnal terposting.</div>
    @include('dokumen._kop-resmi')
    <div class="judul">{{ mb_strtoupper($judul) }}</div>
    <div class="subjudul">{{ $filter->label() }}<br>Dalam rupiah · disusun mengikuti ISAK 35 (entitas berorientasi nonlaba)</div>
    @include('keuangan.laporan', ['jenis' => $jenis, 'd' => $d, 'filter' => $filter])
@endsection
