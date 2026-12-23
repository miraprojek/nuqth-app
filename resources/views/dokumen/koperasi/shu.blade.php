{{-- Penetapan SHU Koperasi (Tahap 12F-2). Semua isi dari $d (beku saat disahkan). --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Accounting\Rupiah;
    use App\Support\Koperasi\AlokasiShu;
    use Illuminate\Support\Carbon;
    $k = $d['komponen'];
    $kurang = fn (int $n): string => $n === 0 ? Rupiah::format(0) : ($n > 0 ? '−' : '+').Rupiah::format(abs($n));
@endphp
@section('judul-berkas', 'SHU Koperasi '.$d['nomor'])
@section('gaya') @include('dokumen.koperasi._gaya') @endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">PENETAPAN SISA HASIL USAHA KOPERASI</div>
    <div class="subjudul">Tahun buku {{ $d['tahun'] }} · Nomor {{ $d['nomor'] }}</div>
    <p style="margin: 1mm 0 2mm">Berdasarkan pembukuan tahun {{ $d['tahun'] }} yang sudah ditutup, sisa hasil usaha (SHU) koperasi dan laundry {{ $d['unit'] }} ditetapkan sebesar <strong>{{ Rupiah::format($d['total']) }}</strong> dengan rincian berikut.</p>

    <div class="bar">1. Perhitungan hasil usaha</div>
    <table class="nilai">
        <tr><td>Pendapatan usaha koperasi dan laundry</td><td class="u">{{ Rupiah::format($k['pendapatan']) }}</td></tr>
        <tr class="zebra"><td>Harga pokok penjualan</td><td class="u">{{ $kurang($k['hpp']) }}</td></tr>
        <tr class="rekap"><td>Laba kotor</td><td class="u">{{ Rupiah::format($k['pendapatan'] - $k['hpp']) }}</td></tr>
        <tr><td>Selisih persediaan</td><td class="u">{{ $kurang($k['selisih_persediaan']) }}</td></tr>
        <tr class="zebra"><td>Selisih kas shift</td><td class="u">{{ $kurang($k['selisih_kas']) }}</td></tr>
        <tr><td>Beban operasional koperasi dan laundry</td><td class="u">{{ $kurang($k['beban_operasional']) }}</td></tr>
        <tr class="rekap"><td>Sisa hasil usaha</td><td class="u">{{ Rupiah::format($k['hasil']) }}</td></tr>
    </table>

    <div class="bar">2. Penetapan penggunaan</div>
    <table class="nilai">
        <tr><th style="text-align: left">Pos</th><th>Akun</th><th>Bagian</th><th>Jumlah</th></tr>
        @foreach ($d['alokasi'] as $a)
            <tr class="{{ $loop->even ? 'zebra' : '' }}"><td>{{ $a['nama'] }}</td><td class="n">{{ $a['akun'] }}</td><td class="n">{{ AlokasiShu::persen($a['bp']) }}</td><td class="u">{{ Rupiah::format($a['nominal']) }}</td></tr>
        @endforeach
        <tr><td colspan="3">Sisa pembulatan, dimasukkan ke cadangan usaha koperasi</td><td class="u">{{ Rupiah::format($d['sisa_pembulatan']) }}</td></tr>
        <tr class="rekap"><td colspan="2">Jumlah</td><td class="n">100%</td><td class="u">{{ Rupiah::format($d['total']) }}</td></tr>
    </table>

    <div class="utuh">
        <div class="kecil" style="margin-top: 1.5mm">Koperasi adalah unit usaha pondok tanpa anggota dan simpanan. Penetapan ini memindahkan aset neto tanpa pembatasan ke pos yang ditentukan dan bukan pembagian laba. Jurnal {{ $d['jurnal'] }}, {{ Carbon::parse($d['tanggal'])->translatedFormat('j F Y') }}.</div>
        @if ($d['catatan'])<div class="catatan"><strong>Catatan:</strong> {{ $d['catatan'] }}</div>@endif
        <x-pdf.ttd :kolom="[['jabatan' => 'Penyusun', 'nama' => $d['penyusun']], ['atas' => ($kop['kota'] !== '' ? $kop['kota'].', ' : '').Carbon::parse($d['disahkan_at'])->translatedFormat('j F Y'), 'jabatan' => 'Pengesah', 'nama' => $d['pengesah']]]" :qr="$qr" />
    </div>
@endsection
