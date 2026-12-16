@extends('layouts.public')

@section('title', pengaturan('pondok.nama'))

{{-- Hero Showcase gelap + kanvas konstelasi (UI v2, D-111/D-112). Isi lengkap (SPMB, berita, agenda) di Fase 10. --}}
@section('hero')
    <section class="nq-pub-hero" data-nq-showcase>
        <canvas class="nq-pub-latar" data-nq-latar data-nq-kepadatan="1.1" aria-hidden="true"></canvas>
        <div class="mx-auto max-w-6xl px-4 py-16 sm:py-24">
            <p class="nq-pub-label" data-nq-muncul style="--i:0">Sistem informasi pondok</p>
            <h1 class="nq-pub-judul" data-nq-muncul style="--i:1">{{ pengaturan('pondok.nama') }}</h1>
            @if (filled(pengaturan('pondok.tagline')))
                <p class="nq-pub-tagline" data-nq-muncul style="--i:2">{{ pengaturan('pondok.tagline') }}</p>
            @endif
            <div class="mt-8 flex flex-wrap gap-3" data-nq-muncul style="--i:3">
                <a href="{{ url('/admin') }}" class="nq-pub-tombol nq-pub-tombol-besar nq-tekan">Masuk</a>
                <a href="{{ route('portal') }}" class="nq-pub-tombol-garis nq-tekan">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</a>
            </div>
        </div>
    </section>
@endsection

@section('content')
    <section class="grid gap-4 sm:grid-cols-3" aria-label="Untuk siapa">
        @foreach ([istilah('santri'), istilah('ustadz'), istilah('wali')] as $peran)
            <div class="nq-pub-kartu">
                <span class="nq-pub-kartu-titik" aria-hidden="true"></span>
                <h2 class="text-lg font-bold text-ink">{{ $peran }}</h2>
                <p class="mt-1 text-sm text-ink-muted">Akses data dan layanan pondok sesuai peran Anda.</p>
            </div>
        @endforeach
    </section>
    <p class="mt-8 text-ink-muted">Beranda lengkap (SPMB, berita, agenda) hadir di tahap berikutnya.</p>
@endsection
