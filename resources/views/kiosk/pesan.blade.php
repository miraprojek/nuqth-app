<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#062B28">
    @isset($lanjut)<meta http-equiv="refresh" content="2;url={{ $lanjut }}">@endisset
    <title>{{ $judul }} · Kiosk</title>
    <x-nq.ikon-tab />
    @vite('resources/css/kiosk.css')
</head>
<body>
    <main class="nq-k-pesan">
        <div class="nq-k-pesan-kotak">
            <h1>{{ $judul }}</h1>
            <p>{{ $pesan }}</p>
            @isset($lanjut)<p><a href="{{ $lanjut }}">Buka layar absen</a></p>@endisset
        </div>
    </main>
</body>
</html>
