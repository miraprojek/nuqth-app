@extends('layouts.portal-akun')

@section('title', 'Brankas berkas')

@section('isi')
    <section class="nq-portal-kartu nq-p-lebar">
        <h1 class="nq-p-judul">Brankas berkas digital</h1>
        <p class="nq-p-redup">Dokumen yang sudah terbit. Hanya Anda dan petugas pondok berizin yang bisa membukanya.</p>
        @if ($brankas === [] && $milikSaya === [])
            <x-nq.empty-state ikon="kosong">Belum ada berkas. Hubungi tata usaha bila ijazah atau rapor Anda seharusnya sudah ada.</x-nq.empty-state>
        @endif
    </section>
    @include('portal._brankas', ['isi' => $brankas])
    @if ($milikSaya !== [])
        <section class="nq-portal-kartu nq-p-lebar"><h2 class="nq-p-judul">Berkas alumni saya</h2></section>
        @include('portal._brankas', ['isi' => $milikSaya])
    @endif
@endsection
