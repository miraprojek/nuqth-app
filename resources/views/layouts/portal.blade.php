<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0B5D4B">
    <title>@yield('title', 'Portal') — {{ pengaturan('pondok.nama') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Kerangka portal santri & wali, mobile-first (SPEC §2 prinsip 5, §15A.5 B; UI v2 Sesi B, D-116):
     header gelap melengkung + area konten sub-halaman + kapsul navigasi bawah (opsional, @section('navbawah')).
     Isi menu & halaman diisi Fase 10. --}}
<body class="nq-portal text-ink antialiased">
    <header class="nq-portal-kepala">
        <div class="nq-portal-kepala-isi">
            <span class="nq-portal-merek">{{ pengaturan('pondok.nama') }}</span>
            <span class="nq-portal-label">Portal</span>
        </div>
        @hasSection('sapaan')
            <p class="nq-portal-sapa">@yield('sapaan')</p>
        @endif
    </header>
    <main @class(['nq-portal-isi', 'nq-portal-ada-nav' => View::hasSection('navbawah')])>
        @yield('content')
    </main>
    @yield('navbawah')
</body>
</html>
