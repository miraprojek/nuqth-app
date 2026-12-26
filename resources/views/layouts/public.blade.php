<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#062B28">
    <title>@yield('title', pengaturan('pondok.nama')) — {{ config('app.name') }}</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-canvas text-ink antialiased">
    {{-- Layout halaman publik (SPEC §6.16, §11; UI v2 §15A.8). Bilah atas gelap Showcase, isi terang. Diisi lengkap di Fase 10. --}}
    <header class="nq-pub-kepala">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ route('beranda') }}" class="nq-pub-merek">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="5" y="5" width="14" height="14" /><rect x="5" y="5" width="14" height="14" transform="rotate(45 12 12)" /></svg>
                <span>{{ pengaturan('pondok.nama') }}</span>
            </a>
            <nav class="flex items-center gap-2" aria-label="Navigasi utama">
                <a href="{{ route('portal') }}" class="nq-pub-tautan hidden sm:inline-flex">Portal</a>
                <a href="{{ url('/admin') }}" class="nq-pub-tombol nq-tekan">Masuk</a>
            </nav>
        </div>
    </header>

    @yield('hero')

    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-10">
        @yield('content')
    </main>

    <footer class="nq-pub-kaki">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-6">
            <span>{{ pengaturan('pondok.nama') }}</span>
            <span class="nq-pub-kaki-redup">{{ config('app.name') }}</span>
        </div>
    </footer>
</body>
</html>
