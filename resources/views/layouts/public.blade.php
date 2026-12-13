<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', pengaturan('pondok.nama')) — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-50 text-stone-900 antialiased">
    {{-- Layout halaman publik (SPEC §6.16, §11). Diisi lengkap di Fase 10. --}}
    <header class="border-b border-stone-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ route('beranda') }}" class="font-semibold text-emerald-800">{{ pengaturan('pondok.nama') }}</a>
            <a href="{{ url('/admin') }}" class="inline-flex min-h-11 items-center rounded-lg bg-emerald-700 px-4 text-sm font-medium text-white hover:bg-emerald-800">Masuk</a>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-10">
        @yield('content')
    </main>
    <footer class="border-t border-stone-200 py-6 text-center text-xs text-stone-500">
        {{ pengaturan('pondok.nama') }} · {{ config('app.name') }}
    </footer>
</body>
</html>
