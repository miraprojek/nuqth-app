@extends('layouts.publik')

@section('title', pengaturan('pondok.nama'))

@php
    $hero = $data['hero'];
    $awan = fn (string $n): string => asset('images/publik/demo/'.$n);
@endphp

@push('kepala')
    @if ($hero !== [])
        <link rel="preload" as="image" href="{{ $hero[0]['besar'] }}" fetchpriority="high">
    @endif
@endpush

{{-- Hero sinematik: slot "hero" Galeri Pondok (cadangan lokal bila kosong). Koreografi di resources/js/publik/hero.js. --}}
@section('hero')
    <section class="nq-hero" data-nq-hero data-nq-gelap aria-roledescription="karusel" aria-label="Sorotan {{ pengaturan('pondok.nama') }}" tabindex="-1">
        @foreach ($hero as $i => $s)
            @php($kategori = \App\Enums\KategoriGaleri::tryFrom($s['kategori']) ?? \App\Enums\KategoriGaleri::Kegiatan)
            <div @class(['nq-hero-slide', 'is-aktif' => $i === 0]) data-nq-slide data-judul="{{ $s['judul_singkat'] }}"
                role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ count($hero) }}">
                <div class="nq-hero-foto" style="--warna: {{ $s['warna'] }}">
                    <img src="{{ $s['besar'] }}" srcset="{{ $s['detail'] }} 1600w, {{ $s['besar'] }} 2400w" sizes="100vw"
                        alt="{{ $s['alt'] }}" @if ($i === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async">
                </div>
                <div class="nq-hero-teks">
                    <div class="nq-wadah">
                        <div class="nq-hero-teks-isi">
                            <span class="nq-hero-label"><x-nq.ikon :nama="$kategori->ikon()" />{{ $s['kategori_label'] }}</span>
                            @if ($i === 0)
                                <h1 class="nq-hero-judul">{{ $s['judul_singkat'] }}</h1>
                            @else
                                <p class="nq-hero-judul" role="heading" aria-level="1">{{ $s['judul_singkat'] }}</p>
                            @endif
                            @if (filled($s['subjudul']))
                                <p class="nq-hero-sub">{{ $s['subjudul'] }}</p>
                            @endif
                            <div class="nq-hero-teks-aksi">
                                <a href="{{ route('publik.program', $s['slug']) }}" class="nq-pil nq-pil--kaca">Lihat program
                                    <x-nq.ikon nama="panah" /></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        <div class="nq-hero-kabut" data-nq-kabut aria-hidden="true"></div>

        <div class="nq-awan-atas" aria-hidden="true">
            <div class="nq-awan-lapis" style="--awan: url('{{ $awan('awan-atas.webp') }}')"></div>
        </div>
        <div class="nq-awan" aria-hidden="true">
            <div class="nq-awan-lapis nq-awan-lapis--2" style="--awan: url('{{ $awan('awan-bawah-2.webp') }}')"></div>
            <div class="nq-awan-lapis nq-awan-lapis--1" style="--awan: url('{{ $awan('awan-bawah-1.webp') }}')"></div>
        </div>
        <div class="nq-hero-pudar" aria-hidden="true"></div>

        @if (count($hero) > 1)
            <div class="nq-rel" data-nq-rel style="--rel-i: 0">
                <div class="nq-rel-teks" data-nq-rel-teks aria-hidden="true">
                    <span class="nq-rel-nomor" data-nq-rel-nomor>01 / {{ str_pad((string) count($hero), 2, '0', STR_PAD_LEFT) }}</span>
                    <span class="nq-rel-nama" data-nq-rel-nama>{{ $hero[0]['judul_singkat'] }}</span>
                </div>
                <ul class="nq-rel-daftar" aria-label="Pilih slide">
                    <li class="nq-rel-garis" aria-hidden="true"></li>
                    @foreach ($hero as $i => $s)
                        <li>
                            <button type="button" class="nq-rel-jempol" data-nq-rel-ke="{{ $i }}" data-judul="{{ $s['judul_singkat'] }}"
                                aria-current="{{ $i === 0 ? 'true' : 'false' }}" aria-label="Slide {{ $i + 1 }}: {{ $s['judul_singkat'] }}" style="--warna: {{ $s['warna'] }}">
                                <img src="{{ $s['mini'] }}" alt="" width="120" height="120" decoding="async">
                            </button>
                        </li>
                    @endforeach
                    <li class="nq-rel-cincin nq-rel-cincin--1" aria-hidden="true"></li>
                    <li class="nq-rel-cincin nq-rel-cincin--2" aria-hidden="true"></li>
                </ul>
            </div>
        @endif
        <p class="nq-sr" aria-live="polite" data-nq-hero-status></p>

        {{-- Bilah SPMB melayang. Tanpa JS: <select> asli + kirim GET ke /daftar. --}}
        <div class="nq-bilah">
            <form class="nq-bilah-form" action="{{ url('/daftar') }}" method="get" data-nq-bilah data-nq-status="{{ url('/daftar/status') }}" aria-label="Mulai pendaftaran santri baru">
                <div class="nq-bilah-kolom" data-nq-bilah-kolom>
                    <label class="nq-bilah-label" id="bilah-unit" for="bilah-unit-pilih">Program / Jenjang</label>
                    <select class="nq-bilah-pilih" id="bilah-unit-pilih" name="unit">
                        @forelse ($pilihanSpmb['unit'] as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @empty
                            <option value="">Semua jenjang</option>
                        @endforelse
                    </select>
                </div>
                <div class="nq-bilah-kolom" data-nq-bilah-kolom>
                    <label class="nq-bilah-label" id="bilah-gelombang" for="bilah-gelombang-pilih">Gelombang</label>
                    <select class="nq-bilah-pilih" id="bilah-gelombang-pilih" name="gelombang">
                        @forelse ($pilihanSpmb['gelombang'] as $id => $nama)
                            <option value="{{ $id }}">{{ $nama }}</option>
                        @empty
                            <option value="">Gelombang aktif</option>
                        @endforelse
                    </select>
                </div>
                <div class="nq-bilah-kolom" data-nq-bilah-kolom>
                    <label class="nq-bilah-label" id="bilah-tujuan" for="bilah-tujuan-pilih">Tujuan</label>
                    <select class="nq-bilah-pilih" id="bilah-tujuan-pilih" name="tujuan">
                        <option value="baru">Daftar Baru</option>
                        <option value="status">Cek Status</option>
                    </select>
                </div>
                <div class="nq-bilah-kolom" data-nq-bilah-kolom>
                    <label class="nq-bilah-label" id="bilah-tipe" for="bilah-tipe-pilih">Tipe Asrama</label>
                    <select class="nq-bilah-pilih" id="bilah-tipe-pilih" name="tipe_asrama">
                        @foreach ($pilihanSpmb['tipe'] as $nilai => $label)
                            <option value="{{ $nilai }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="nq-bilah-aksi">
                    <span>Lanjutkan</span>
                    <span class="nq-bilah-aksi-ikon"><x-nq.ikon nama="panah" /></span>
                </button>
            </form>
        </div>
    </section>
@endsection

@section('content')
    <section class="nq-program" id="program" aria-labelledby="judul-program">
        <div class="nq-wadah">
            <div class="nq-seksi-kepala">
                <div>
                    <span class="nq-label-atas">Program unggulan</span>
                    <h2 class="nq-judul-editorial" id="judul-program">Hidup &amp; belajar di pondok</h2>
                </div>
                <a href="{{ route('publik.galeri') }}" class="nq-pil nq-pil--garis">Lihat Semua <x-nq.ikon nama="panah" /></a>
            </div>
            <ul class="nq-kartu-grid">
                @foreach ($data['unggulan'] as $i => $k)
                    @include('publik.partials.kartu', ['k' => $k, 'i' => $i])
                @endforeach
            </ul>
        </div>
    </section>

    <section class="nq-seksi" aria-labelledby="judul-angka">
        <div class="nq-wadah">
            <h2 class="nq-sr" id="judul-angka">Pondok dalam angka</h2>
            <dl class="nq-angka-grid">
                @foreach (['santri' => istilah('santri').' aktif', 'ustadz' => istilah('ustadz'), 'unit' => 'Jenjang pendidikan', 'kamar' => 'Kamar asrama'] as $kunci => $label)
                    <div class="nq-angka-sel">
                        <dt>{{ $label }}</dt>
                        <dd class="nq-angka-besar">{{ number_format($data['angka'][$kunci], 0, ',', '.') }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    <section class="nq-seksi">
        <div class="nq-wadah nq-dua-kolom">
            <div>
                <div class="nq-seksi-kepala">
                    <h2 class="nq-judul-editorial">Kabar pondok</h2>
                    <a href="{{ route('publik.berita') }}" class="nq-pil nq-pil--garis nq-pil--kecil">Semua berita</a>
                </div>
                @if ($data['berita'] === [])
                    <p class="nq-kosong">Belum ada berita yang diterbitkan.</p>
                @else
                    <ul class="nq-berita-daftar">
                        @foreach ($data['berita'] as $b)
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
                @endif
            </div>
            <div>
                <div class="nq-seksi-kepala">
                    <h2 class="nq-judul-editorial">Agenda</h2>
                </div>
                @if ($data['agenda'] === [])
                    <p class="nq-kosong">Belum ada agenda terdekat.</p>
                @else
                    <ul class="nq-agenda">
                        @foreach ($data['agenda'] as $a)
                            @php($mulai = \Illuminate\Support\Carbon::parse($a['mulai']))
                            <li>
                                <span class="nq-agenda-tgl"><b>{{ $mulai->format('j') }}</b><small>{{ $mulai->translatedFormat('M') }}</small></span>
                                <span>
                                    <h3>{{ $a['judul'] }}</h3>
                                    <p>{{ ucfirst($a['jenis']) }}@if ($a['selesai'] !== $a['mulai']) · s.d. {{ \Illuminate\Support\Carbon::parse($a['selesai'])->translatedFormat('j F') }}@endif</p>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </section>

    <section class="nq-seksi">
        <div class="nq-wadah">
            <div class="nq-ajakan" data-nq-gelap style="--pola: url('{{ asset('images/publik/pola-bintang8.svg') }}')">
                <div>
                    <span class="nq-label-atas" style="color: var(--nuqth-gold-warm)">SPMB Online</span>
                    <h2 class="nq-judul-editorial">Pendaftaran santri baru</h2>
                    <p>Isi formulir dari ponsel, unggah berkas, lalu pantau status seleksi dengan nomor pendaftaran Anda.</p>
                </div>
                <div class="nq-ajakan-aksi">
                    <a href="{{ url('/daftar') }}" class="nq-pil nq-pil--emas">Daftar Sekarang</a>
                    <a href="{{ url('/daftar/status') }}" class="nq-pil nq-pil--kaca">Cek Status</a>
                </div>
            </div>
        </div>
    </section>

    @include('publik.partials.tpl-detail')
@endsection
