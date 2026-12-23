{{-- Purchase Order koperasi (Tahap 12F-1). Semua isi dari $d (beku saat dipesan). Tiga baris terakhir disatukan dengan tanda tangan supaya tidak ada halaman yatim. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Accounting\Rupiah;
    use App\Support\Telepon;
    use Illuminate\Support\Carbon;
    $tgl = fn (?string $t): string => $t === null ? '–' : Carbon::parse($t)->translatedFormat('j F Y');
    $baris = array_values($d['item']);
    $awal = array_slice($baris, 0, max(0, count($baris) - 3));
    $akhir = array_slice($baris, count($awal));
    $v = $d['vendor'];
@endphp
@section('judul-berkas', 'Purchase Order '.$d['nomor'])
@section('gaya') @include('dokumen.koperasi._gaya') @endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">PURCHASE ORDER</div>
    <div class="subjudul">Nomor {{ $d['nomor'] }} · {{ $tgl($d['tanggal']) }}</div>
    <x-pdf.identitas :kiri="[['Kepada', $v['nama']], ['Narahubung', $v['kontak']], ['Telepon', Telepon::tampil($v['telepon'])], ['Alamat', $v['alamat']]]"
        :kanan="[['Pemesan', $d['outlet']], ['Perkiraan datang', $tgl($d['perkiraan_datang'])]]" />
    <p style="margin: 1mm 0 2mm">Mohon dikirim barang berikut dengan harga yang sudah disepakati. Cantumkan nomor pesanan ini pada faktur dan surat jalan.</p>
    @if ($awal !== [])
        <table class="nilai tetap">
            @include('dokumen.koperasi._po-kepala')
            <tbody>@foreach ($awal as $n => $i) @include('dokumen.koperasi._po-baris', ['n' => $n]) @endforeach</tbody>
        </table>
    @endif
    <div class="utuh">
        <table class="nilai tetap{{ $awal !== [] ? ' lanjut' : '' }}">
            @includeWhen($awal === [], 'dokumen.koperasi._po-kepala')
            <tbody>
                @foreach ($akhir as $n => $i) @include('dokumen.koperasi._po-baris', ['n' => count($awal) + $n]) @endforeach
                <tr class="rekap"><td colspan="5">Total pesanan</td><td class="u">{{ Rupiah::format($d['total']) }}</td></tr>
            </tbody>
        </table>
        @if ($d['catatan'])<div class="catatan"><strong>Catatan:</strong> {{ $d['catatan'] }}</div>@endif
        <x-pdf.ttd :kolom="[['jabatan' => 'Pemesan', 'nama' => $d['pengaju']], ['jabatan' => 'Menyetujui', 'nama' => $d['penyetuju']], ['jabatan' => 'Penerima pesanan (vendor)']]" :qr="$qr" />
    </div>
@endsection
