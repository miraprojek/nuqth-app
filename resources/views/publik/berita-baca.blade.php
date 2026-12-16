@extends('layouts.publik')

@section('title', $b->judul)
@section('deskripsi', $b->ringkasan ?: $b->judul)
@section('nav-aktif', 'berita')

@section('content')
    <article class="nq-halaman nq-wadah">
        <ol class="nq-remah" aria-label="Remah roti">
            <li><a href="{{ route('beranda') }}">Beranda</a></li>
            <li><a href="{{ route('publik.berita') }}">Berita</a></li>
            <li><span aria-current="page">{{ $b->judul }}</span></li>
        </ol>
        <header class="nq-halaman-kepala">
            <h1 class="nq-judul-editorial">{{ $b->judul }}</h1>
            <p class="nq-prosa-meta"><time datetime="{{ $b->terbit_pada?->toDateString() }}">{{ $b->terbit_pada?->translatedFormat('l, j F Y') }}</time></p>
        </header>
        @if ($b->foto_asli)
            <figure class="nq-prosa-sampul" style="--warna: {{ $b->warnaLatar() }}">
                <img src="{{ $b->urlFoto('detail') }}" alt="" decoding="async">
            </figure>
        @endif
        {{-- Isi sudah disanitasi HtmlAman saat disimpan (SimpanBerita). --}}
        <div class="nq-prosa">{!! $b->isi !!}</div>

        @if ($lain->isNotEmpty())
            <section class="nq-seksi">
                <h2 class="nq-judul-editorial" style="margin-bottom: 20px">Berita lain</h2>
                <ul class="nq-berita-daftar">
                    @foreach ($lain as $x)
                        <li>
                            <a href="{{ route('publik.berita.baca', $x->slug) }}" class="nq-berita">
                                <span class="nq-berita-foto" style="--warna: {{ $x->warnaLatar() }}">
                                    @if ($x->foto_asli)
                                        <img src="{{ $x->urlFoto('kartu') }}" alt="" loading="lazy">
                                    @endif
                                </span>
                                <span><time>{{ $x->terbit_pada?->translatedFormat('j F Y') }}</time><h3>{{ $x->judul }}</h3></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
@endsection
