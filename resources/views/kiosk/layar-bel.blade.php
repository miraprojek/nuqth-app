<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#062B28">
    <title>{{ $perangkat->nama }} · Layar Bel</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/kiosk.css', 'resources/js/layanan-kiosk.js'])
</head>
{{-- Layar Bel (Zona Showcase §15A.8): dibaca dari jauh — jam besar, jadwal salat, riwayat bel, ticker pengumuman. --}}
<body class="nq-k" data-nq-layar="bel" data-status="{{ route('layar-bel.status') }}">
<div class="nq-k-layar nq-bel">
    <header class="nq-k-kepala">
        <div class="nq-k-identitas">
            <div class="nq-k-pondok">{{ $namaPondok }}</div>
            <div class="nq-k-mode">{{ $perangkat->nama }} · Layar Bel</div>
        </div>
        <div class="nq-bel-tanggal">
            <div id="tanggalMasehi">{{ now()->translatedFormat('l, j F Y') }}</div>
            <div id="tanggalHijriah" class="nq-bel-hijriah">—</div>
        </div>
    </header>

    <main class="nq-bel-isi">
        <section class="nq-bel-utama" aria-live="polite">
            <div class="nq-bel-jam" id="jam" aria-label="Jam">--.--</div>
            <div class="nq-bel-berikut" id="berikut">Memuat jadwal…</div>
            <div class="nq-bel-dering" id="dering" hidden>
                <svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                <span id="deringLabel"></span>
            </div>
        </section>

        <section class="nq-bel-panel">
            <h2>Jadwal salat hari ini</h2>
            <ol class="nq-bel-salat" id="salat"></ol>
            <p class="nq-bel-ket">Kriteria Kemenag, ihtiyat {{ (int) pengaturan('salat.ihtiyat_menit', 2) }} menit.</p>
        </section>

        <section class="nq-bel-panel">
            <h2>Bel hari ini</h2>
            <ol class="nq-bel-riwayat" id="riwayat"><li class="nq-bel-kosong">Belum ada bel berbunyi.</li></ol>
        </section>
    </main>

    <footer class="nq-bel-ticker" aria-label="Pengumuman">
        <span class="nq-bel-ticker-label">Pengumuman</span>
        <div class="nq-bel-ticker-isi"><span id="ticker">—</span></div>
    </footer>
</div>

<div class="nq-k-mulai" id="mulai">
    <canvas class="nq-k-latar" data-nq-latar data-nq-kepadatan="1" aria-hidden="true"></canvas>
    <div class="nq-k-mulai-kotak">
        <h1>Layar bel siap</h1>
        <p>Ketuk sekali agar peramban mengizinkan suara bel diputar. Biarkan layar ini menyala.</p>
        <button type="button" class="nq-k-tombol" id="tombolMulai">Mulai layar bel</button>
    </div>
</div>
<p class="nq-bel-luring" id="luring" hidden role="alert">⚠ Koneksi terputus — bel terjadwal tetap tercatat di server, layar akan menyusul.</p>
</body>
</html>
