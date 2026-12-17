@extends('layouts.publik')

@section('title', 'Galeri')
@section('nav-aktif', 'galeri')

@section('content')
    <div class="nq-halaman nq-wadah">
        <header class="nq-halaman-kepala">
            <span class="nq-label-atas">Galeri pondok</span>
            <h1 class="nq-judul-editorial">Suasana {{ pengaturan('pondok.nama') }}</h1>
            <p>Asrama, halaqah tahfidz, kelas, fasilitas, dan kegiatan {{ mb_strtolower(istilah('santri')) }} sehari-hari.</p>
        </header>

        <ul class="nq-saring" aria-label="Saring kategori">
            <li><a href="{{ route('publik.galeri') }}" @if ($kategori === null) aria-current="page" @endif>Semua</a></li>
            @foreach ($semuaKategori as $k)
                <li><a href="{{ route('publik.galeri', ['kategori' => $k->value]) }}" @if ($kategori === $k) aria-current="page" @endif><x-nq.ikon :nama="$k->ikon()" />{{ $k->getLabel() }}</a></li>
            @endforeach
        </ul>

        @if ($kartu === [])
            <p class="nq-kosong">Belum ada foto untuk kategori ini.</p>
        @else
            <ul class="nq-kartu-grid">
                @foreach ($kartu as $i => $k)
                    @include('publik.partials.kartu', ['k' => $k, 'i' => $i])
                @endforeach
            </ul>
        @endif
    </div>
    @include('publik.partials.tpl-detail')
@endsection
