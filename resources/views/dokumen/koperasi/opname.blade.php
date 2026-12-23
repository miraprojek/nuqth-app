{{-- Berita Acara Stock Opname (Tahap 12F-1). Semua isi dari $d (beku saat disahkan). Tiga baris terakhir disatukan dengan tanda tangan supaya tidak ada halaman yatim. --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Accounting\Rupiah;
    use Illuminate\Support\Carbon;
    $t = Carbon::parse($d['tanggal']);
    $baris = array_values($d['item']);
    $awal = array_slice($baris, 0, max(0, count($baris) - 3));
    $akhir = array_slice($baris, count($awal));
    $rp = fn (int $n): string => $n === 0 ? Rupiah::format(0) : ($n < 0 ? '−' : '+').Rupiah::format(abs($n));
@endphp
@section('judul-berkas', 'Berita Acara Stock Opname '.$d['nomor'])
@section('gaya') @include('dokumen.koperasi._gaya') @endsection
@section('isi')
    <x-pdf.kop :logo="$pondok['logo'] ?? null" :nama="$kop['unit']" :atas="$kop['yayasan']" :npsn="$kop['npsn']" :alamat="$kop['alamat']" :kontak="$kop['kontak']" />
    <div class="judul">BERITA ACARA STOCK OPNAME</div>
    <div class="subjudul">Nomor {{ $d['nomor'] }} · {{ $d['outlet'] }}</div>
    <p style="margin: 1mm 0 2mm">Pada hari {{ $t->translatedFormat('l, j F Y') }} telah dilakukan penghitungan fisik persediaan di {{ $d['outlet'] }} oleh {{ implode(', ', $d['penghitung']) ?: 'petugas' }}, dengan hasil sebagai berikut.</p>
    <table class="kpi"><tr>
        <td><div class="l">Barang dihitung</div><div class="v">{{ $d['dihitung'] }}</div></td>
        <td><div class="l">Cocok</div><div class="v">{{ $d['cocok'] }}</div></td>
        <td><div class="l">Nilai kurang</div><div class="v">{{ $rp($d['nilai_kurang']) }}</div></td>
        <td><div class="l">Nilai lebih</div><div class="v">{{ $rp($d['nilai_lebih']) }}</div></td>
    </tr></table>
    @if ($awal !== [])
        <table class="nilai tetap">
            @include('dokumen.koperasi._opname-kepala')
            <tbody>@foreach ($awal as $n => $i) @include('dokumen.koperasi._opname-baris', ['n' => $n]) @endforeach</tbody>
        </table>
    @endif
    <div class="utuh">
        <table class="nilai tetap{{ $awal !== [] ? ' lanjut' : '' }}">
            @includeWhen($awal === [], 'dokumen.koperasi._opname-kepala')
            <tbody>
                @foreach ($akhir as $n => $i) @include('dokumen.koperasi._opname-baris', ['n' => count($awal) + $n]) @endforeach
                <tr class="rekap"><td colspan="5">Selisih bersih yang dijurnal{{ $d['jurnal'] ? ' ('.$d['jurnal'].')' : '' }}</td><td class="u">{{ $rp($d['nilai_selisih']) }}</td><td></td></tr>
            </tbody>
        </table>
        @if ($d['belum_dihitung'] > 0)<div class="kecil" style="margin-top: 1mm">{{ $d['belum_dihitung'] }} barang tidak dihitung pada sesi ini dan stoknya tidak berubah.</div>@endif
        @if ($d['catatan'])<div class="catatan"><strong>Catatan:</strong> {{ $d['catatan'] }}</div>@endif
        <x-pdf.ttd :kolom="[['jabatan' => 'Penghitung', 'nama' => $d['pengaju']], ['atas' => ($kop['kota'] !== '' ? $kop['kota'].', ' : '').Carbon::parse($d['disahkan_at'])->translatedFormat('j F Y'), 'jabatan' => 'Pengesah', 'nama' => $d['pengesah']]]" :qr="$qr" />
    </div>
@endsection
