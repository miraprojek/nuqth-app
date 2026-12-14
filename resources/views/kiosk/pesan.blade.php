<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @isset($lanjut)<meta http-equiv="refresh" content="2;url={{ $lanjut }}">@endisset
    <title>{{ $judul }} · Kiosk</title>
    <style>
        body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; font-family:system-ui,-apple-system,"Segoe UI",sans-serif; background:#0f172a; color:#e2e8f0; padding:1.5rem; box-sizing:border-box; }
        .kotak { max-width:28rem; text-align:center; }
        h1 { font-size:1.5rem; margin:0 0 .75rem; }
        p { color:#94a3b8; line-height:1.5; }
        a { color:#34d399; }
    </style>
</head>
<body>
    <div class="kotak">
        <h1>{{ $judul }}</h1>
        <p>{{ $pesan }}</p>
        @isset($lanjut)<p><a href="{{ $lanjut }}">Buka layar absen</a></p>@endisset
    </div>
</body>
</html>
