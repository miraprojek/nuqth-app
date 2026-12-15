<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#006D63">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Ujian' }} — CBT {{ pengaturan('pondok.nama') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Layout CBT bebas distraksi (SPEC §15A): kanvas #F9FBFB, tanpa navigasi situs. --}}
<body class="nq-cbt min-h-screen bg-canvas text-ink antialiased">
    {{ $slot }}
</body>
</html>
