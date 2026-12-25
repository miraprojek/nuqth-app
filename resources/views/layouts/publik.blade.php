<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="@yield('warna-tema', '#07120F')">
    <meta name="description" content="@yield('deskripsi', pengaturan('pondok.tagline') ?: 'Profil, program, dan pendaftaran santri baru '.pengaturan('pondok.nama'))">
    <title>@yield('title', pengaturan('pondok.nama')) — {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/publik/ikon/ikon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/publik/ikon/ikon-192.png') }}">
    @stack('kepala')
    @vite(['resources/css/publik.css', 'resources/js/publik.js'])
</head>
{{-- Portal Publik (Fase 10, D-117). Beranda memakai palet website induk lewat nq-pb--beranda (D-250); halaman lain di kanvas Kabut Zamrud. --}}
<body @class(['nq-pb', 'nq-pb--terang' => ! View::hasSection('hero'), 'nq-pb--beranda' => request()->routeIs('beranda')])>
    <a href="#isi" class="nq-sr">Lompat ke isi</a>

    @php
        // Beranda mengirim $navSembunyi dan $navAksi supaya menu hanya memuat bagian yang benar-benar ada isinya.
        $navAktif = trim($__env->yieldContent('nav-aktif'));
        $logo = pengaturan('pondok.logo');
        $nav = array_diff_key([
            'program' => ['Program', route('beranda').'#program'],
            'galeri' => ['Galeri', route('publik.galeri')],
            'spmb' => ['SPMB Online', url('/daftar')],
            'berita' => ['Berita', route('publik.berita')],
        ], array_flip($navSembunyi ?? []));
        $navAksi ??= [['Daftar SPMB', url('/daftar'), 'emas'], ['Masuk Portal', route('portal'), 'garis']];
    @endphp
    <header class="nq-pb-nav" data-nq-navbar>
        <div class="nq-wadah nq-pb-nav-isi">
            <a href="{{ route('beranda') }}" class="nq-pb-merek" aria-label="{{ pengaturan('pondok.nama') }} — beranda">
                @if (is_string($logo) && $logo !== '')
                    <img src="{{ \App\Support\Publik\AsetPublik::url($logo) }}" alt="" width="40" height="40" class="nq-pb-logo">
                @else
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="5" y="5" width="14" height="14" /><rect x="5" y="5" width="14" height="14" transform="rotate(45 12 12)" /></svg>
                @endif
                <span>{{ pengaturan('pondok.nama') }}</span>
            </a>
            <nav aria-label="Navigasi utama">
                <ul class="nq-pb-tautan">
                    @foreach ($nav as $kunci => [$label, $url])
                        <li><a href="{{ $url }}" @if ($navAktif === $kunci) aria-current="page" @endif>{{ $label }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <div class="nq-pb-aksi">
                @foreach ($navAksi as [$label, $url, $gaya])
                    <a href="{{ $url }}" @class(['nq-pil nq-pil--kecil nq-pil--'.$gaya, 'nq-pil--garis-nav' => $gaya === 'garis'])>{{ $label }}</a>
                @endforeach
                <button type="button" class="nq-pb-menu-tombol" data-nq-menu aria-expanded="false" aria-controls="nq-pb-lembar" aria-label="Buka menu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
                </button>
            </div>
        </div>
    </header>
    <div class="nq-pb-lembar" id="nq-pb-lembar" hidden>
        <ul>
            @foreach ($nav as [$label, $url])
                <li><a href="{{ $url }}">{{ $label }}</a></li>
            @endforeach
        </ul>
        <div class="nq-pb-lembar-aksi">
            @foreach ($navAksi as [$label, $url, $gaya])
                <a href="{{ $url }}" class="nq-pil nq-pil--{{ $gaya }}">{{ $label }}</a>
            @endforeach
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
            @if ($jelajah = array_diff_key($nav, ['spmb' => 1]))
                <div>
                    <h2>Jelajahi</h2>
                    <ul>
                        @foreach ($jelajah as [$label, $url])
                            <li><a href="{{ $url }}">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div>
                <h2>Layanan</h2>
                <ul>
                    @isset($nav['spmb'])
                        <li><a href="{{ url('/daftar') }}">SPMB Online</a></li>
                        <li><a href="{{ url('/daftar/status') }}">Cek Status Kelulusan</a></li>
                    @endisset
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
            <a href="https://nuqth.id" rel="noopener">Ditenagai oleh NUQTH APP</a>
        </div>
    </footer>

    @stack('akhir')
</body>
</html>
