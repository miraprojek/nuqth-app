<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0B5D4B">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Tugas Ujian' }} — {{ pengaturan('pondok.nama') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Tugas ujian di HP (Tahap 12C-2, D-151): Zona Operasional, kanvas terang, tanpa navigasi panel. --}}
<body class="nq-cbt nq-tugas min-h-screen bg-canvas text-ink antialiased">
    {{ $slot }}
</body>
</html>
