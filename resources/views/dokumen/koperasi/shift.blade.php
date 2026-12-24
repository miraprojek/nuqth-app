{{-- Laporan Shift & Setoran Kasir (Tahap 12F-1). Semua isi dari $d (beku saat verifikasi). Tabel barang disatukan dengan tanda tangan supaya tidak ada halaman yatim. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Accounting\Rupiah;
    use App\Queries\Koperasi\RingkasanShift;
    use Illuminate\Support\Carbon;
    $rp = fn (?int $n): string => Rupiah::format((int) $n);
    $jam = fn (?string $t): string => $t === null ? '–' : Carbon::parse($t)->translatedFormat('j M Y, H.i');
    $barang = array_slice($d['barang'], 0, 12);
    $sisa = array_slice($d['barang'], 12);
    $pecahan = collect($d['pecahan'])->filter()->sortKeysDesc();
@endphp
@section('judul-berkas', 'Laporan Shift '.$d['nomor'])
@section('kelas-body', 'padat')
@section('gaya') @include('dokumen.koperasi._gaya') @endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">LAPORAN SHIFT DAN SETORAN KASIR</div>
    <div class="subjudul">Nomor {{ $d['nomor'] }} · {{ $d['outlet'] }}</div>
    <x-pdf.identitas :kiri="[['Kasir', $d['kasir']], ['Dibuka', $jam($d['dibuka_at'])], ['Ditutup', $jam($d['ditutup_at'])]]"
        :kanan="[['Pemverifikasi', $d['pemverifikasi']], ['Diverifikasi', $jam($d['diverifikasi_at'])], ['Nomor jurnal', $d['jurnal'] ?? 'Tanpa jurnal']]" />
    <table class="kpi"><tr>
        <td><div class="l">Kas seharusnya</div><div class="v">{{ $rp($d['kas_sistem']) }}</div></td>
        <td><div class="l">Uang di laci</div><div class="v">{{ $rp($d['kas_fisik']) }}</div></td>
        <td><div class="l">Selisih</div><div class="v">{{ RingkasanShift::teksSelisih($d['selisih']) }}</div></td>
        <td><div class="l">Setoran</div><div class="v">{{ $rp($d['setoran']) }}</div></td>
    </tr></table>

    <div class="bar">1. Perhitungan kas</div>
    <table class="nilai">
        <tr><td>Modal awal</td><td class="u">{{ $rp($d['modal_awal']) }}</td></tr>
        <tr class="zebra"><td>Penjualan tunai ({{ $d['tunai_n'] }} transaksi)</td><td class="u">{{ $rp($d['tunai']) }}</td></tr>
        <tr><td>Pengembalian tunai ({{ count($d['pengembalian']) }} transaksi)</td><td class="u">{{ $d['kembali'] > 0 ? '−' : '' }}{{ $rp($d['kembali']) }}</td></tr>
        <tr class="rekap"><td>Kas yang seharusnya ada</td><td class="u">{{ $rp($d['kas_sistem']) }}</td></tr>
        <tr><td>Uang yang dihitung di laci</td><td class="u">{{ $rp($d['kas_fisik']) }}</td></tr>
        <tr class="zebra"><td>Selisih</td><td class="u">{{ RingkasanShift::teksSelisih($d['selisih']) }}</td></tr>
        <tr><td>Disetor ke {{ $d['akun_setoran'] ?? 'rekening lain' }}</td><td class="u">{{ $rp($d['setoran']) }}</td></tr>
        <tr class="rekap"><td>Ditinggal sebagai modal berikutnya</td><td class="u">{{ $rp($d['kas_fisik'] - $d['setoran']) }}</td></tr>
        <tr><td>Penjualan dengan saldo {{ mb_strtolower(istilah('santri')) }} ({{ $d['saldo_n'] }} transaksi), tidak masuk laci</td><td class="u">{{ $rp($d['saldo']) }}</td></tr>
        @if (($d['saldo_pegawai_n'] ?? 0) > 0)
            <tr class="zebra"><td>Penjualan dengan saldo pegawai ({{ $d['saldo_pegawai_n'] }} transaksi), tidak masuk laci</td><td class="u">{{ $rp($d['saldo_pegawai']) }}</td></tr>
        @endif
    </table>

    @if ($pecahan->isNotEmpty())
        <div class="utuh">
            <div class="bar">2. Rincian uang laci</div>
            <table class="nilai">
                <tr><th style="text-align: left">Pecahan</th><th>Lembar atau keping</th><th>Jumlah</th></tr>
                @foreach ($pecahan as $nominal => $n)
                    <tr class="{{ $loop->even ? 'zebra' : '' }}"><td>{{ $rp((int) $nominal) }}</td><td class="n">{{ $n }}</td><td class="u">{{ $rp((int) $nominal * $n) }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="utuh">
        <div class="bar">{{ $pecahan->isNotEmpty() ? 3 : 2 }}. Barang terjual</div>
        @if ($barang === [])
            <div class="kecil">Tidak ada penjualan pada shift ini.</div>
        @else
            <table class="nilai">
                <tr><th style="text-align: left">Barang</th><th>Jumlah</th><th>Nilai</th></tr>
                @foreach ($barang as $b)
                    <tr class="{{ $loop->even ? 'zebra' : '' }}"><td>{{ $b['nama'] }}</td><td class="n">{{ $b['qty'] }}</td><td class="u">{{ $rp($b['subtotal']) }}</td></tr>
                @endforeach
                @if ($sisa !== [])<tr><td>{{ count($sisa) }} barang lain</td><td class="n">{{ array_sum(array_column($sisa, 'qty')) }}</td><td class="u">{{ $rp((int) array_sum(array_column($sisa, 'subtotal'))) }}</td></tr>@endif
                <tr class="rekap"><td>Jumlah</td><td class="n">{{ array_sum(array_column($d['barang'], 'qty')) }}</td><td class="u">{{ $rp((int) array_sum(array_column($d['barang'], 'subtotal'))) }}</td></tr>
            </table>
        @endif
        @if ($d['catatan_kasir'] || $d['catatan_verifikasi'])
            <div class="catatan">
                @if ($d['catatan_kasir'])<div><strong>Catatan kasir:</strong> {{ $d['catatan_kasir'] }}</div>@endif
                @if ($d['catatan_verifikasi'])<div><strong>Catatan pemverifikasi:</strong> {{ $d['catatan_verifikasi'] }}</div>@endif
            </div>
        @endif
        <x-pdf.ttd :kolom="[['jabatan' => 'Kasir', 'nama' => $d['kasir']], ['atas' => ($kop['kota'] !== '' ? $kop['kota'].', ' : '').Carbon::parse($d['diverifikasi_at'])->translatedFormat('j F Y'), 'jabatan' => 'Pemverifikasi', 'nama' => $d['pemverifikasi']]]" :qr="$qr" />
    </div>
@endsection
