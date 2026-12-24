{{-- Kwitansi pembayaran santri, setengah A4 lanskap (docs/STANDAR-PDF.md). --}}
@extends('dokumen._layout-dokumen')
@php
    use App\Accounting\Rupiah;
    $s = $p->santri;
    $baris = $p->alokasi->map(fn ($a): array => [$a->tagihan?->judul().($a->tagihan ? ' ('.$a->tagihan->nomor.')' : ''), Rupiah::format($a->jumlah)])->all();
    if ($p->titipan > 0) {
        $baris[] = ['Kelebihan bayar, disimpan sebagai saldo titipan', Rupiah::format($p->titipan)];
    }
    if ($p->kode_unik > 0) {
        $baris[] = ['Kode unik transfer', Rupiah::format($p->kode_unik)];
    }
@endphp
@section('judul-berkas', 'Kwitansi '.$p->nomor)
@section('kelas-body', 'padat')
@section('isi')
    @if ($p->status === \App\Models\Pembayaran::BATAL)<div class="draf" style="top: 45mm; font-size: 44pt">DIBATALKAN</div>@endif
    @include('dokumen._kop-resmi')
    <div class="judul">KWITANSI</div>
    <div class="subjudul">Nomor {{ $p->nomor }}</div>
    <x-pdf.identitas :kiri="[['Telah terima dari', $p->penyetor ?: istilah('wali').' '.$s?->nama], ['Untuk '.mb_strtolower(istilah('santri')), $s?->nama]]"
        :kanan="[['Tanggal', $p->tanggal->translatedFormat('j F Y').' · '.$p->metode->getLabel()], ['NIS / Kelas', $s?->nis.' / '.($s?->kelas->nama ?? '–')]]" />
    <x-pdf.tabel :kolom="[['Pembayaran untuk', null], ['Jumlah', 40, 'u']]" :baris="$baris" :total="['Jumlah diterima', Rupiah::format($p->jumlah_diterima)]">
        <div class="terbilang">Terbilang: {{ $terbilang }}</div>
        <x-pdf.ttd :kolom="[['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$p->tanggal->translatedFormat('j F Y'), 'jabatan' => 'Penerima,', 'nama' => $p->penerima?->name ?? 'Bendahara']]"><div class="kecil ket-ttd">{{ $p->akunKas ? 'Diterima di '.$p->akunKas->nama.'. ' : '' }}Kwitansi dibuat oleh sistem; sah tanpa tanda tangan basah bila nomor tercatat di NUQTH APP.</div></x-pdf.ttd>
    </x-pdf.tabel>
@endsection
