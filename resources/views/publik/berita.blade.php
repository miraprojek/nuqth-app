@extends('layouts.publik')

@section('title', 'Berita')
@section('nav-aktif', 'berita')

@section('content')
    <div class="nq-halaman nq-wadah">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">Kabar pondok</span>
            <h1 class="nq-judul-editorial">Berita</h1>
        </header>

        @if ($berita->isEmpty())
            <p class="nq-kosong">Belum ada berita yang diterbitkan.</p>
        @else
            <ul class="nq-berita-daftar">
                @foreach ($berita as $b)
                    <li>
                        <a href="{{ route('publik.berita.baca', $b->slug) }}" class="nq-berita">
                            <span class="nq-berita-foto" style="--warna: {{ $b->warnaLatar() }}">
                                @if ($b->foto_asli)
                                    <img src="{{ $b->urlFoto('kartu') }}" alt="" loading="lazy" decoding="async">
                                @endif
                            </span>
                            <span>
                                <time datetime="{{ $b->terbit_pada?->toDateString() }}">{{ $b->terbit_pada?->translatedFormat('j F Y') }}</time>
                                <h2 style="margin: 4px 0; font-size: 1rem; line-height: 1.35">{{ $b->judul }}</h2>
                                @if (filled($b->ringkasan))
                                    <p>{{ $b->ringkasan }}</p>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <nav class="nq-paginasi" aria-label="Halaman berita">
                @if ($berita->previousPageUrl())
                    <a href="{{ $berita->previousPageUrl() }}" class="nq-pil nq-pil--garis nq-pil--kecil">Sebelumnya</a>
                @endif
                @if ($berita->nextPageUrl())
                    <a href="{{ $berita->nextPageUrl() }}" class="nq-pil nq-pil--garis nq-pil--kecil">Berikutnya</a>
                @endif
            </nav>
        @endif
    </div>
@endsection
