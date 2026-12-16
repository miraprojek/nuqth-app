<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#07120F">
    <meta name="description" content="@yield('deskripsi', pengaturan('pondok.tagline') ?: 'Profil, program, dan pendaftaran santri baru '.pengaturan('pondok.nama'))">
    <title>@yield('title', pengaturan('pondok.nama')) — {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/publik/ikon/ikon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/publik/ikon/ikon-192.png') }}">
    @stack('kepala')
    @vite(['resources/css/publik.css', 'resources/js/publik.js'])
</head>
{{-- Portal Publik sinematik (Fase 10, D-117). Zona Showcase gelap hanya di hero; isi di kanvas Kabut Zamrud. --}}
<body @class(['nq-pb', 'nq-pb--terang' => ! View::hasSection('hero')])>
    <a href="#isi" class="nq-sr">Lompat ke isi</a>

    @php($navAktif = trim($__env->yieldContent('nav-aktif')))
    <header class="nq-pb-nav" data-nq-navbar>
        <div class="nq-wadah nq-pb-nav-isi">
            <a href="{{ route('beranda') }}" class="nq-pb-merek" aria-label="{{ pengaturan('pondok.nama') }} — beranda">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="5" y="5" width="14" height="14" /><rect x="5" y="5" width="14" height="14" transform="rotate(45 12 12)" /></svg>
                <span>{{ pengaturan('pondok.nama') }}</span>
            </a>
            <nav aria-label="Navigasi utama">
                <ul class="nq-pb-tautan">
                    <li><a href="{{ route('beranda') }}#program" @if ($navAktif === 'program') aria-current="page" @endif>Program</a></li>
                    <li><a href="{{ route('publik.galeri') }}" @if ($navAktif === 'galeri') aria-current="page" @endif>Galeri</a></li>
                    <li><a href="{{ url('/daftar') }}" @if ($navAktif === 'spmb') aria-current="page" @endif>SPMB Online</a></li>
                    <li><a href="{{ route('publik.berita') }}" @if ($navAktif === 'berita') aria-current="page" @endif>Berita</a></li>
                </ul>
            </nav>
            <div class="nq-pb-aksi">
                <a href="{{ url('/daftar') }}" class="nq-pil nq-pil--emas nq-pil--kecil">Daftar SPMB</a>
                <a href="{{ route('portal') }}" class="nq-pil nq-pil--garis nq-pil--garis-nav nq-pil--kecil">Masuk Portal</a>
                <button type="button" class="nq-pb-menu-tombol" data-nq-menu aria-expanded="false" aria-controls="nq-pb-lembar" aria-label="Buka menu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
                </button>
            </div>
        </div>
    </header>
    <div class="nq-pb-lembar" id="nq-pb-lembar" hidden>
        <ul>
            <li><a href="{{ route('beranda') }}#program">Program</a></li>
            <li><a href="{{ route('publik.galeri') }}">Galeri</a></li>
            <li><a href="{{ url('/daftar') }}">SPMB Online</a></li>
            <li><a href="{{ route('publik.berita') }}">Berita</a></li>
        </ul>
        <div class="nq-pb-lembar-aksi">
            <a href="{{ url('/daftar') }}" class="nq-pil nq-pil--emas">Daftar SPMB</a>
            <a href="{{ route('portal') }}" class="nq-pil nq-pil--garis">Masuk Portal</a>
        </div>
    </div>

    @yield('hero')

    <main id="isi">
        @yield('content')
    </main>

    <footer class="nq-pb-kaki" data-nq-gelap>
        <div class="nq-wadah nq-pb-kaki-grid">
            <div>
                <h2>{{ pengaturan('pondok.nama') }}</h2>
                @if (filled(pengaturan('pondok.tagline')))
                    <p>{{ pengaturan('pondok.tagline') }}</p>
                @endif
                @if (filled(pengaturan('pondok.alamat')))
                    <p>{{ pengaturan('pondok.alamat') }}</p>
                @endif
            </div>
            <div>
                <h2>Jelajahi</h2>
                <ul>
                    <li><a href="{{ route('beranda') }}#program">Program</a></li>
                    <li><a href="{{ route('publik.galeri') }}">Galeri</a></li>
                    <li><a href="{{ route('publik.berita') }}">Berita</a></li>
                </ul>
            </div>
            <div>
                <h2>Layanan</h2>
                <ul>
                    <li><a href="{{ url('/daftar') }}">SPMB Online</a></li>
                    <li><a href="{{ url('/daftar/status') }}">Cek Status Kelulusan</a></li>
                    <li><a href="{{ route('portal') }}">Portal {{ istilah('santri') }} &amp; {{ istilah('wali') }}</a></li>
                </ul>
            </div>
            <div>
                <h2>Kontak &amp; privasi</h2>
                <ul>
                    @if (filled(pengaturan('pondok.telepon')))
                        <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', (string) pengaturan('pondok.telepon')) }}" class="nq-angka">{{ pengaturan('pondok.telepon') }}</a></li>
                    @endif
                    @if (filled(pengaturan('pondok.email')))
                        <li><a href="mailto:{{ pengaturan('pondok.email') }}">{{ pengaturan('pondok.email') }}</a></li>
                    @endif
                    <li><a href="{{ route('publik.privasi') }}">Kebijakan Privasi</a></li>
                    <li><a href="{{ route('publik.hapus-data') }}">Permintaan Hapus Data</a></li>
                    <li><a href="{{ route('bsan.lapor') }}">Lapor Aman</a></li>
                </ul>
            </div>
        </div>
        <div class="nq-wadah nq-pb-kaki-bawah">
            <span>© <span class="nq-angka">{{ now()->year }}</span> {{ pengaturan('pondok.nama') }}</span>
            <span>{{ config('app.name') }}</span>
        </div>
    </footer>

    @stack('akhir')
</body>
</html>
