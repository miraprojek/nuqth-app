@extends('layouts.publik')

{{--
    Beranda sebagai pintu masuk operasional, senada website induk (D-250). Semua isi dari pengaturan dan basis data:
    $unit, $spmb (null = modul mati, [] = belum dibuka), $galeri, $berita, $agenda. Bagian yang kosong tidak dirender.
--}}
@section('title', pengaturan('pondok.nama'))
@section('warna-tema', '#0D5C58')

@php
    $nama = (string) pengaturan('pondok.nama');
    $santri = istilah('santri');
    $portalLabel = 'Portal '.$santri.' & '.istilah('wali');
    $pola = "--pola: url('".asset('images/publik/pola-bintang8.svg')."')";

    // Topbar, lembar menu, dan kaki di layout mengikuti isi yang benar-benar ada.
    $navSembunyi = array_keys(array_filter(['program' => true, 'galeri' => $galeri === [], 'spmb' => $spmb === null, 'berita' => $berita === []]));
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
                    <a href="{{ route('portal') }}" class="nq-pil nq-pil--emas nq-kilau">{{ $portalLabel }}</a>
                    @if (! empty($spmb))
                        <a href="{{ url('/daftar') }}" class="nq-pil nq-pil--ivory">Daftar SPMB</a>
                    @endif
                    <a href="{{ route('filament.admin.auth.login') }}" class="nq-pil nq-pil--tepi">Masuk Panel Pengurus/{{ istilah('ustadz') }}</a>
                </div>
            </div>

            {{-- Emblem Rub el Hizb bertingkat dengan Nuqthoh di pusat. --}}
            <svg class="nq-emblem" viewBox="-200 -200 400 400" width="440" height="440" fill="none" stroke="currentColor" aria-hidden="true" focusable="false">
                <circle r="196" stroke-opacity="0.35" />
                <circle r="184" stroke-opacity="0.7" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.1 12.04" />
                <g stroke-width="1.5"><rect x="-122" y="-122" width="244" height="244" style="fill: var(--nq-pb-ink); fill-opacity: 0.22" /><rect x="-122" y="-122" width="244" height="244" transform="rotate(45)" style="fill: var(--nq-pb-ink); fill-opacity: 0.22" /></g>
                <g stroke-opacity="0.5"><rect x="-108" y="-108" width="216" height="216" /><rect x="-108" y="-108" width="216" height="216" transform="rotate(45)" /></g>
                <path stroke-opacity="0.75" d="M0-108 76.4 76.4-108 0 76.4-76.4 0 108-76.4-76.4 108 0-76.4 76.4Z" />
                <circle r="41" style="fill: var(--nq-pb-ink); fill-opacity: 0.5" stroke-opacity="0.75" />
                <g stroke="none" fill="currentColor">
                    <rect x="-11" y="-11" width="22" height="22" transform="rotate(45)" />
                    @foreach (range(0, 315, 45) as $sudut)
                        <rect x="-4" y="-4" width="8" height="8" transform="rotate({{ $sudut }}) translate(0 -152) rotate(45)" />
                    @endforeach
                </g>
            </svg>
        </div>
    </section>
@endsection

@section('content')
    <section class="nq-seksi" id="layanan" aria-labelledby="judul-layanan">
        <div class="nq-wadah">
            <h2 class="nq-judul-seksi" id="judul-layanan"><i class="nq-nuqthoh" aria-hidden="true"></i>Layanan</h2>
            <div class="nq-pintu">
                <article @class(['nq-pintu-kartu nq-pintu-kartu--utama is-tautan nq-masuk-halus', 'nq-pintu-kartu--lebar' => $spmb !== null, 'nq-pintu-kartu--penuh' => $spmb === null]) style="--i: 5">
                    <h3>{{ $portalLabel }}</h3>
                    <p>Masuk dengan email, NISN, atau nomor HP yang terdaftar di pondok.</p>
                    <ul class="nq-pintu-isi">
                        @foreach (['nilai' => 'Nilai dan rapor', 'absen' => 'Kehadiran', 'tahfidz' => 'Hafalan', 'tagihan' => 'Tagihan', 'izin' => 'Izin pulang', 'pesan' => 'Pesan'] as $ikon => $isi)
                            <li><x-nq.ikon :nama="$ikon" />{{ $isi }}</li>
                        @endforeach
                    </ul>
                    <div class="nq-pintu-kaki"><a href="{{ route('portal') }}" class="nq-pil nq-pil--zamrud nq-tautan-penuh">Buka Portal</a></div>
                </article>

                @if ($spmb !== null)
                    <article class="nq-pintu-kartu is-tautan nq-masuk-halus" style="--i: 6">
                        <span class="nq-pintu-ikon"><x-nq.ikon nama="daftar" /></span>
                        <h3>Pendaftaran {{ $santri }} baru</h3>
                        @if ($spmb === [])
                            <p>Pendaftaran belum dibuka. Yang sudah mendaftar tetap bisa melihat status seleksinya.</p>
                        @else
                            <ul class="nq-gelombang">
                                @foreach ($spmb as $g)
                                    <li><a href="{{ url('/daftar') }}?gelombang={{ $g['id'] }}">
                                        <b>{{ $g['nama'] }}@if (count($unit) > 1), {{ $g['unit'] }}@endif</b>
                                        <small>Dibuka sampai {{ \Illuminate\Support\Carbon::parse($g['tutup'])->translatedFormat('j F Y') }}</small>
                                    </a></li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="nq-pintu-kaki">
                            @if ($spmb !== [])
                                <a href="{{ url('/daftar') }}" class="nq-pil nq-pil--zamrud nq-tautan-penuh">Daftar SPMB</a>
                            @endif
                            <a href="{{ url('/daftar/status') }}" @class(['nq-pil nq-pil--pucat', 'nq-tautan-penuh' => $spmb === []])>Cek Status</a>
                        </div>
                    </article>
                @endif

                <article class="nq-pintu-kartu nq-masuk-halus" style="--i: 7">
                    <span class="nq-pintu-ikon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16" /><path d="M8 8h3v3H8zM13 8h3v3h-3zM8 13h3v3H8zM13.5 13.5h.01M16 16h.01M16 13.5h.01M13.5 16h.01" /></svg></span>
                    <h3>Verifikasi dokumen</h3>
                    <p>Arahkan kamera HP ke kode QR pada rapor, transkrip, ijazah, atau surat resmi. Hasil keasliannya terbuka di <b>{{ request()->getHost() }}</b>.</p>
                </article>

                <article class="nq-pintu-kartu nq-pintu-kartu--lebar nq-masuk-halus" style="--i: 8">
                    <h3>Pasang Portal di HP</h3>
                    <p>Portal bisa dibuka dari layar utama seperti aplikasi, tanpa mengunduh dari toko aplikasi.</p>
                    <div class="nq-pasang">
                        <div>
                            <h4>Android, lewat Chrome</h4>
                            <ol><li>Buka Portal lalu masuk.</li><li>Ketuk menu titik tiga di kanan atas.</li><li>Pilih Tambahkan ke layar utama.</li></ol>
                        </div>
                        <div>
                            <h4>iPhone, lewat Safari</h4>
                            <ol><li>Buka Portal lalu masuk.</li><li>Ketuk tombol Bagikan.</li><li>Pilih Tambahkan ke Layar Utama.</li></ol>
                        </div>
                    </div>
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
