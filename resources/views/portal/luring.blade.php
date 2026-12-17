@extends('layouts.portal')

@section('title', 'Tidak ada koneksi')

@section('content')
    <section class="nq-portal-kartu">
        <x-nq.empty-state judul="Sedang luring" ikon="kosong">
            Periksa koneksi internet Anda, lalu muat ulang halaman. Data pribadi tidak disimpan di perangkat.
        </x-nq.empty-state>
        <a href="{{ url('/portal') }}" class="nq-p-tombol">Coba lagi</a>
    </section>
@endsection
