{{-- Kwitansi donasi, setengah A4 lanskap (docs/STANDAR-PDF.md). --}}
@extends('dokumen._layout-dokumen')
@php use App\Accounting\Rupiah; @endphp
@section('judul-berkas', 'Kwitansi Donasi '.$d->nomor)
@section('kelas-body', 'padat')
@section('isi')
    @if (($d->status?->value ?? $d->status) === 'batal')<div class="draf" style="top: 45mm; font-size: 44pt">DIBATALKAN</div>@endif
    @include('dokumen._kop-resmi')
    <div class="judul">KWITANSI DONASI</div>
    <div class="subjudul">Nomor {{ $d->nomor }}</div>
    @include('dokumen._data', ['baris' => [
        ['Telah terima dari', $d->anonim ? 'Hamba Allah' : $d->nama_donatur],
        ['Tanggal', $d->tanggal->translatedFormat('j F Y').($d->akunKas ? ' · '.$d->akunKas->nama : '')],
        $d->keterangan ? ['Keterangan', $d->keterangan] : null,
    ]])
    <x-pdf.tabel :kolom="[['Peruntukan', null], ['Dana', 60], ['Jumlah', 40, 'u']]" :baris="[[$d->kampanye?->nama ?? 'Infak umum', $d->dana->getLabel(), Rupiah::format($d->jumlah)]]" :total="['Jumlah diterima', Rupiah::format($d->jumlah)]">
        <div class="terbilang">Terbilang: {{ $terbilang }}</div>
        <x-pdf.ttd :kolom="[['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$d->tanggal->translatedFormat('j F Y'), 'jabatan' => 'Penerima,', 'nama' => 'Bendahara']]"><div class="kecil ket-ttd">Jazakumullahu khairan. Semoga menjadi amal jariyah.</div></x-pdf.ttd>
    </x-pdf.tabel>
@endsection
