<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#062B28">
    <title>Ruang Tunggu · {{ $event->nama }}</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/kiosk.css', 'resources/js/layar-lisan.js'])
</head>
{{-- Layar Ruang Tunggu ujian lisan (Zona Showcase §15A.8, D-158): tanpa nama/NIS/kelas; diperbarui tiap 5 detik. --}}
<body class="nq-k" data-nq-layar-lisan="{{ route('layar.lisan.data', $token) }}">
<div class="nq-k-layar nq-ll">
    <header class="nq-k-kepala">
        <div class="nq-k-identitas">
            <div class="nq-k-pondok">{{ $event->nama }}</div>
            <div class="nq-k-mode">Ruang Tunggu Ujian Lisan</div>
        </div>
        <div class="nq-angka nq-ll-jam" data-ll-jam>{{ now()->format('H.i') }}</div>
    </header>
    <p class="nq-ll-kosong" data-ll-kosong @if ($pos !== []) hidden @endif>Belum ada majelis hari ini.</p>
    <ul class="nq-ll-grid" aria-live="polite" data-ll-daftar>
        @foreach ($pos as $p)
            <li class="nq-ll-pos" data-pos="{{ $p['pos'] }}">
                <div class="nq-ll-pos-kepala"><strong class="nq-kode" data-f="pos">{{ $p['pos'] }}</strong> <span data-f="mapel">{{ $p['mapel'] }}</span></div>
                <p class="nq-ll-kelompok" data-f="kelompok">{{ $p['kelompok'] }}</p>
                <p class="nq-ll-ket" data-f="label">{{ $p['final'] ? '✓ Selesai' : 'Sedang diuji' }}</p>
                <p class="nq-angka nq-ll-nomor" data-f="sekarang">{{ $p['final'] ? '' : ($p['sekarang'] ?? '–') }}</p>
                <p class="nq-ll-ket" data-f="dipanggil">{{ $p['dipanggil'] ? 'Dipanggil: '.implode(', ', $p['dipanggil']) : '' }}</p>
                <p class="nq-ll-ket" data-f="berikut">{{ $p['final'] ? '' : 'Berikutnya '.($p['berikut'] ?? '–').' · sisa '.$p['sisa'] }}</p>
            </li>
        @endforeach
    </ul>
</div>
</body>
</html>
