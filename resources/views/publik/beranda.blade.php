@extends('layouts.publik')

{{--
    Beranda sebagai pintu masuk operasional, senada website induk (D-250, D-251). Semua isi dari pengaturan dan basis data:
    $hero, $unit, $spmb (null = modul mati, [] = belum dibuka), $koperasi, $galeri (tanpa foto hero), $berita, $agenda. Bagian yang kosong tidak dirender.
--}}
@section('title', pengaturan('pondok.nama'))
@section('warna-tema', '#0D5C58')

@php
    $nama = (string) pengaturan('pondok.nama');
    $santri = istilah('santri');
    $portalLabel = 'Portal '.$santri.' & '.istilah('wali');
    $pola = "--pola: url('".asset('images/publik/pola-bintang8.svg')."')";

    // Satu gelombang terbuka langsung dipilihkan; lebih dari satu dipilih di halaman pendaftaran.
    $urlDaftar = url('/daftar').(count($spmb ?? []) === 1 ? '?gelombang='.$spmb[0]['id'] : '');

    // Topbar, lembar menu, dan kaki di layout mengikuti isi yang benar-benar ada.
    $navSembunyi = array_keys(array_filter(['program' => true, 'galeri' => ! $adaGaleri, 'spmb' => $spmb === null, 'berita' => $berita === []]));
    $navAksi = [[$portalLabel, route('portal'), 'emas'], ['Masuk', route('filament.admin.auth.login'), 'garis']];
@endphp

@section('hero')
    <section class="nq-muka" data-nq-gelap aria-labelledby="judul-beranda" style="{{ $pola }}">
        <div class="nq-wadah nq-muka-isi">
            <div>
                @if (filled(pengaturan('pondok.nama_arab')))
                    <p class="nq-muka-arab nq-masuk-halus"><i class="nq-nuqthoh" aria-hidden="true"></i><x-nq.arab>{{ pengaturan('pondok.nama_arab') }}</x-nq.arab></p>
                @endif
                <h1 id="judul-beranda" @class(['nq-masuk-halus is-judul', 'is-panjang' => mb_strlen($nama) > 32])>{{ $nama }}</h1>
                @if (filled(pengaturan('pondok.tagline')))
                    <p class="nq-muka-tagline nq-masuk-halus" style="--i: 1">{{ pengaturan('pondok.tagline') }}</p>
                @endif
                @if ($unit !== [])
                    <ul class="nq-muka-unit nq-masuk-halus" style="--i: 2" aria-label="Unit pendidikan">
                        @foreach (array_values($unit) as $k => $u)
                            <li class="nq-kilau" style="--k: {{ min($k, 6) }}">{{ $u }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="nq-muka-ringkas nq-masuk-halus" style="--i: 3">Nilai, kehadiran, hafalan, dan tagihan {{ $santri }} dalam satu akun. Pengurus dan {{ istilah('ustadz') }} bekerja lewat panel.</p>
                <div class="nq-muka-aksi nq-masuk-halus" style="--i: 4">
                    <a href="{{ route('portal') }}" class="nq-pil nq-pil--emas nq-kilau">{{ $portalLabel }}<x-nq.ikon nama="panah" /></a>
                    <a href="{{ route('filament.admin.auth.login') }}" class="nq-pil nq-pil--tepi">Masuk Panel Pengurus/{{ istilah('ustadz') }}</a>
                    @if (! empty($spmb))
                        <a href="{{ $urlDaftar }}" class="nq-muka-spmb"><b>Daftar SPMB Online</b><small>{{ count($spmb) > 1 ? count($spmb).' gelombang' : $spmb[0]['nama'] }} dibuka</small></a>
                    @endif
                </div>
            </div>

            {{-- Foto pondok (D-251): Galeri slot hero, lalu "Foto utama beranda", lalu emblem. --}}
            @if ($hero === [])
                @include('publik.partials.emblem', ['kelas' => 'nq-emblem'])
            @else
                <div class="nq-bingkai" @if (count($hero) > 1) data-nq-hero-foto role="group" aria-roledescription="karusel" aria-label="Foto {{ $nama }}" @endif>
                    @include('publik.partials.emblem', ['kelas' => 'nq-emblem nq-emblem--latar'])
                    @foreach (range(1, 4) as $sudut)
                        <i class="nq-bingkai-sudut" aria-hidden="true"></i>
                    @endforeach
                    <div class="nq-bingkai-foto">
                        @foreach ($hero as $i => $f)
                            <figure @class(['nq-bingkai-slide', 'is-aktif' => $i === 0]) data-nq-hero-slide style="--warna: {{ $f['warna'] }}"{{ $i > 0 ? ' hidden' : '' }}>
                                <img src="{{ $f['src'] }}" alt="{{ $f['alt'] }}" width="1600" height="1200" decoding="async" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif>
                                @if (filled($f['judul']))
                                    <figcaption class="nq-bingkai-judul">{{ $f['judul'] }}</figcaption>
                                @endif
                            </figure>
                        @endforeach
                    </div>
                    @if (count($hero) > 1)
                        <div class="nq-bingkai-kendali" data-nq-hero-kendali hidden>
                            @foreach ($hero as $i => $f)
                                <button type="button" class="nq-bingkai-titik" data-nq-hero-ke="{{ $i }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}" aria-label="Foto {{ $i + 1 }} dari {{ count($hero) }}: {{ $f['judul'] }}"></button>
                            @endforeach
                            <button type="button" class="nq-bingkai-jeda" data-nq-hero-jeda aria-label="Jeda pergantian foto">
                                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path class="is-ikon-jeda" d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z" /><path class="is-ikon-putar" d="M8 5v14l11-7z" /></svg>
                            </button>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </section>
@endsection

@section('content')
    <section class="nq-gading" id="layanan" aria-labelledby="judul-layanan">
        <div class="nq-wadah">
            <h2 class="nq-judul-seksi" id="judul-layanan"><x-nq.ikon nama="mutu" />Akses Layanan &amp; Portal Operasional</h2>
            <div class="nq-layan">
                <article class="nq-layan-kartu is-tautan nq-masuk-halus" style="--i: 5">
                    <x-nq.ikon nama="pengguna" />
                    <h3><a href="{{ route('portal') }}" class="nq-tautan-penuh">{{ $portalLabel }}</a></h3>
                    <p>Kehadiran, setoran tahfidz, nilai rapor, dan izin pulang.</p>
                </article>

                @if ($spmb !== null)
                    <article class="nq-layan-kartu is-tautan nq-masuk-halus" style="--i: 6">
                        <x-nq.ikon nama="kalender" />
                        <h3><a href="{{ $spmb === [] ? url('/daftar/status') : $urlDaftar }}" class="nq-tautan-penuh">Pendaftaran SPMB</a></h3>
                        @if ($spmb === [])
                            <p>Pendaftaran belum dibuka. Status seleksi tetap bisa dilihat.</p>
                        @else
                            <p>{{ $spmb[0]['nama'] }}@if (count($unit) > 1), {{ $spmb[0]['unit'] }}@endif sampai <span class="nq-angka">{{ \Illuminate\Support\Carbon::parse($spmb[0]['tutup'])->translatedFormat('j F Y') }}</span>@if (count($spmb) > 1), dan {{ count($spmb) - 1 }} gelombang lain @endif.</p>
                        @endif
                        <a href="{{ url('/daftar/status') }}" class="nq-layan-tautan">Cek Status</a>
                    </article>
                @endif

                @if ($koperasi)
                    <article class="nq-layan-kartu is-tautan nq-masuk-halus" style="--i: 7">
                        <x-nq.ikon nama="saldo" />
                        <h3><a href="{{ route('portal.tagihan') }}" class="nq-tautan-penuh">Koperasi &amp; POS Cashless</a></h3>
                        <p>Pantau saldo uang saku dan riwayat belanja {{ $santri }}.</p>
                    </article>
                @endif

                <article class="nq-layan-kartu nq-masuk-halus" style="--i: 8">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16" /><path d="M8 8h3v3H8zM13 8h3v3h-3zM8 13h3v3H8zM13.5 13.5h.01M16 16h.01M16 13.5h.01M13.5 16h.01" /></svg>
                    <h3>Verifikasi Dokumen QR</h3>
                    <p>Arahkan kamera HP ke kode QR rapor, ijazah, atau surat resmi. Hasilnya terbuka di <b>{{ request()->getHost() }}</b>.</p>
                </article>

                <article class="nq-layan-kartu nq-masuk-halus" style="--i: 9">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6.5" y="3" width="11" height="18" rx="2.5" /><path d="M10.5 18h3" /></svg>
                    <h3>Pasang Portal PWA</h3>
                    <p>Buka Portal dari layar utama HP, tanpa toko aplikasi.</p>
                    <details class="nq-pasang">
                        <summary class="nq-layan-tautan">Cara memasang</summary>
                        <div class="nq-pasang-isi">
                            <h4>Android, lewat Chrome</h4>
                            <ol><li>Buka Portal lalu masuk.</li><li>Ketuk menu titik tiga di kanan atas.</li><li>Pilih Tambahkan ke layar utama.</li></ol>
                            <h4>iPhone, lewat Safari</h4>
                            <ol><li>Buka Portal lalu masuk.</li><li>Ketuk tombol Bagikan.</li><li>Pilih Tambahkan ke Layar Utama.</li></ol>
                        </div>
                    </details>
                </article>
            </div>
        </div>
    </section>

    @if ($galeri !== [])
        <section class="nq-seksi" id="program" aria-labelledby="judul-galeri">
            <div class="nq-wadah">
                <div class="nq-seksi-kepala">
                    <h2 class="nq-judul-seksi" id="judul-galeri"><i class="nq-nuqthoh" aria-hidden="true"></i>Galeri pondok</h2>
                    <a href="{{ route('publik.galeri') }}" class="nq-pil nq-pil--garis">Semua foto</a>
                </div>
                <ul class="nq-kartu-grid">
                    @foreach ($galeri as $i => $k)
                        @include('publik.partials.kartu', ['k' => $k, 'i' => $i, 'malas' => true])
                    @endforeach
                </ul>
            </div>
        </section>
        @include('publik.partials.tpl-detail')
    @endif

    @if ($berita !== [] || $agenda !== [])
        <section class="nq-seksi" style="{{ $pola }}">
            <div @class(['nq-wadah', 'nq-dua-kolom' => $berita !== [] && $agenda !== []])>
                @if ($berita !== [])
                    <div>
                        <div class="nq-seksi-kepala">
                            <h2 class="nq-judul-seksi"><i class="nq-nuqthoh" aria-hidden="true"></i>Kabar pondok</h2>
                            <a href="{{ route('publik.berita') }}" class="nq-pil nq-pil--garis">Semua berita</a>
                        </div>
                        <ul class="nq-berita-daftar">
                            @foreach ($berita as $b)
                                <li>
                                    <a href="{{ route('publik.berita.baca', $b['slug']) }}" class="nq-berita">
                                        <span class="nq-berita-foto" style="--warna: {{ $b['warna'] }}">
                                            @if ($b['kartu'])
                                                <img src="{{ $b['kartu'] }}" alt="" loading="lazy" decoding="async">
                                            @endif
                                        </span>
                                        <span>
                                            <time>{{ $b['tanggal'] }}</time>
                                            <h3>{{ $b['judul'] }}</h3>
                                            @if (filled($b['ringkasan']))
                                                <p>{{ $b['ringkasan'] }}</p>
                                            @endif
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($agenda !== [])
                    <div>
                        <div class="nq-seksi-kepala">
                            <h2 class="nq-judul-seksi"><i class="nq-nuqthoh" aria-hidden="true"></i>Agenda</h2>
                        </div>
                        <ul class="nq-agenda">
                            @foreach ($agenda as $a)
                                @php($mulai = \Illuminate\Support\Carbon::parse($a['mulai']))
                                <li>
                                    <span class="nq-agenda-tgl"><b>{{ $mulai->format('j') }}</b><small>{{ $mulai->translatedFormat('M') }}</small></span>
                                    <span>
                                        <h3>{{ $a['judul'] }}</h3>
                                        <p>{{ ucfirst($a['jenis']) }}@if ($a['selesai'] !== $a['mulai']), sampai {{ \Illuminate\Support\Carbon::parse($a['selesai'])->translatedFormat('j F') }}@endif</p>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </section>
    @endif
@endsection
