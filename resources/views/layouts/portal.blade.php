<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0D5C58">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal') — {{ pengaturan('pondok.nama') }}</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="192x192" href="/images/publik/ikon/ikon-192.png">
    <link rel="apple-touch-icon" href="/images/publik/ikon/ikon-192.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Kerangka portal santri & wali, mobile-first (SPEC §2 prinsip 5, §11, §15A.5 B; D-116, D-118):
     header gelap melengkung + area konten sub-halaman + kapsul navigasi bawah (@section('navbawah')).
     ≥ 1024 px: konten melebar menjadi bento terang 2 kolom; kapsul tetap di bawah tengah. --}}
<body class="nq-portal text-ink antialiased" data-nq-portal>
    <a href="#isi" class="nq-p-lewati">Lewati ke konten</a>
    <header class="nq-portal-kepala" data-nq-tur="portal-kepala">
        <div class="nq-portal-kepala-isi">
            <span class="nq-portal-merek">{{ pengaturan('pondok.nama') }}</span>
            @hasSection('kepala-aksi')
                @yield('kepala-aksi')
            @else
                <span class="nq-portal-label">Portal</span>
            @endif
        </div>
        @hasSection('sapaan')
            <p class="nq-portal-sapa">@yield('sapaan')</p>
        @endif
        @yield('kepala-bawah')
    </header>
    <main id="isi" @class(['nq-portal-isi', 'nq-portal-ada-nav' => View::hasSection('navbawah')])>
        @if (session('pesan'))
            <p class="nq-p-kabar nq-p-kabar-ok" role="status">{{ session('pesan') }}</p>
        @endif
        @if (session('galat'))
            <p class="nq-p-kabar nq-p-kabar-galat" role="alert">{{ session('galat') }}</p>
        @endif
        @yield('content')
    </main>
    @yield('navbawah')
    @yield('lembar')
</body>
</html>
