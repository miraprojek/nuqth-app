<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0D5C58">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Ujian' }} — CBT {{ pengaturan('pondok.nama') }}</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Layout CBT bebas distraksi (SPEC §15A v1.3): kanvas --nuqth-canvas rendah silau, tanpa navigasi situs. --}}
<body class="nq-cbt min-h-screen bg-canvas text-ink antialiased">
    {{ $slot }}
</body>
</html>
