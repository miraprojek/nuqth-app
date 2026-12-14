<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#006D63">
    <title>@yield('title', 'Portal') — {{ pengaturan('pondok.nama') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    {{-- Layout portal santri & wali, mobile-first (SPEC §2 prinsip 5). Diisi di Fase 10. --}}
    <header class="sticky top-0 z-10 border-b-2 border-gold-warm bg-primary text-white">
        <div class="mx-auto flex max-w-md items-center justify-between px-4 py-3">
            <span class="font-semibold">{{ pengaturan('pondok.nama') }}</span>
            <span class="text-xs opacity-80">Portal</span>
        </div>
    </header>
    <main class="mx-auto max-w-md px-4 py-6">
        @yield('content')
    </main>
</body>
</html>
