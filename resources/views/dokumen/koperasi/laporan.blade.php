{{-- Laporan Koperasi berjalan (Tahap 12F-2). Tanpa QR karena angkanya bisa berubah; isi dari LaporanKoperasi::untuk(). --}}
@extends('dokumen._layout-dokumen')
@php use App\Accounting\Rupiah; use App\Queries\Koperasi\LaporanKoperasi; @endphp
@section('judul-berkas', 'Laporan Koperasi')
@section('kelas-body', 'padat')
@section('gaya') @include('dokumen.koperasi._gaya') @endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">LAPORAN KOPERASI</div>
    <div class="subjudul">{{ $l['periode'] }} · {{ $l['cakupan'] }}</div>
    <table class="kpi"><tr>
        @foreach ($l['angka'] as [$label, $nilai])<td><div class="l">{{ $label }}</div><div class="v">{{ Rupiah::format($nilai) }}</div></td>@endforeach
    </tr></table>
    @foreach ($l['tabel'] as $n => $t)
        <div @class(['utuh' => count($t['baris']) <= 12])>
            <div class="bar">{{ $n + 1 }}. {{ $t['judul'] }}</div>
            @if ($t['baris'] === [])
                <div class="kecil">Tidak ada data pada periode ini.</div>
            @else
                <table class="nilai">
                    <thead><tr>@foreach ($t['kolom'] as [$nama, $jenis])<th style="text-align: {{ $jenis === 'teks' ? 'left' : 'right' }}">{{ $nama }}</th>@endforeach</tr></thead>
                    @foreach ($t['baris'] as $b)
                        <tr class="{{ $loop->even ? 'zebra' : '' }}">@foreach ($b as $i => $v)<td class="{{ $t['kolom'][$i][1] === 'teks' ? '' : 'u' }}">{{ LaporanKoperasi::sel($v, $t['kolom'][$i][1]) }}</td>@endforeach</tr>
                    @endforeach
                    @if ($t['total'])
                        <tr class="rekap">@foreach ($t['total'] as $i => $v)<td class="{{ $t['kolom'][$i][1] === 'teks' ? '' : 'u' }}">{{ LaporanKoperasi::sel($v, $t['kolom'][$i][1]) }}</td>@endforeach</tr>
                    @endif
                </table>
            @endif
            @if ($t['catatan'])<div class="kecil">{{ $t['catatan'] }}</div>@endif
        </div>
    @endforeach
    <div class="kecil" style="margin-top: 2mm">Dicetak {{ now()->translatedFormat('j F Y, H.i') }}. Laporan berjalan, bukan dokumen beku: angka bisa berubah bila ada pembatalan atau jurnal baru.</div>
@endsection
