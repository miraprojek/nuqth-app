<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#006D63">
    <title>@yield('title', pengaturan('pondok.nama')) — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    {{-- Layout halaman publik (SPEC §6.16, §11). Diisi lengkap di Fase 10. --}}
    <header class="border-b border-garis bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ route('beranda') }}" class="font-semibold text-primary">{{ pengaturan('pondok.nama') }}</a>
            <a href="{{ url('/admin') }}" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-4 text-sm font-medium text-white hover:bg-primary-hover">Masuk</a>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-10">
        @yield('content')
    </main>
    <footer class="border-t border-garis py-6 text-center text-xs text-ink-muted">
        {{ pengaturan('pondok.nama') }} · {{ config('app.name') }}
    </footer>
</body>
</html>
