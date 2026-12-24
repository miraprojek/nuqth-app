{{-- Surat keterangan mutasi santri (docs/STANDAR-PDF.md). --}}
@extends('dokumen._layout-dokumen')
@php
    use Illuminate\Support\HtmlString;
    $sejak = 'terhitung sejak '.$mutasi->tanggal->translatedFormat('j F Y');
    $uraian = match ($mutasi->jenis->value) {
        'masuk' => 'telah diterima sebagai '.mb_strtolower(istilah('santri')).' '.($mutasi->unitTujuan->nama ?? $pondok['nama']).' '.$sejak.($mutasi->sekolah_asal ? ', pindahan dari '.$mutasi->sekolah_asal : '').'.',
        'keluar' => 'telah keluar dari '.($mutasi->unitAsal->nama ?? $pondok['nama']).' '.$sejak.($mutasi->sekolah_tujuan ? ' dan pindah ke '.$mutasi->sekolah_tujuan : '').'.',
        default => 'telah pindah dari '.($mutasi->unitAsal->nama ?? '–').' ke '.($mutasi->unitTujuan->nama ?? '–').' di lingkungan '.$pondok['nama'].' '.$sejak.'.',
    };
@endphp
@section('judul-berkas', 'Surat Mutasi '.$mutasi->nomor_surat)
@section('gaya') @include('dokumen.surat._gaya') @endsection
@section('isi')
<div class="isi-surat">
    @include('dokumen._kop-resmi')
    <div class="judul-garis">SURAT KETERANGAN {{ mb_strtoupper($mutasi->jenis->getLabel()) }}</div>
    <div class="nomor-surat">Nomor: {{ $mutasi->nomor_surat }}</div>
    <p>Yang bertanda tangan di bawah ini menerangkan bahwa:</p>
    @include('dokumen._data', ['baris' => [
        ['Nama', new HtmlString('<strong>'.e($santri->nama).'</strong>')],
        ['NIS / NISN', $santri->nis.' / '.($santri->nisn ?? '–')],
        ['Tempat, tanggal lahir', ($santri->tempat_lahir ?? '–').', '.($santri->tanggal_lahir?->translatedFormat('j F Y') ?? '–')],
        ['Jenis kelamin', $santri->jk->getLabel()],
    ]])
    <p>{{ $uraian }}</p>
    <p>Alasan: {{ $mutasi->alasan }}</p>
    <div class="utuh">
        <p>Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.</p>
        <x-pdf.ttd :kolom="[null, ['atas' => ($kop['kota'] ? $kop['kota'].', ' : '').$mutasi->tanggal->translatedFormat('j F Y'), 'jabatan' => ($penandatangan ? 'Kepala Unit' : istilah('mudir')).',', 'nama' => $penandatangan]]" />
    </div>
</div>
@endsection
