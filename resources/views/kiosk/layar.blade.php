<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#062B28">
    <title>{{ $perangkat->nama }} · Kiosk</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/kiosk.css', 'resources/js/kiosk.js'])
</head>
<body class="nq-k">
<div class="nq-k-layar">
    <header class="nq-k-kepala" data-nq-muncul style="--i:0">
        <svg class="nq-k-sirkuit" viewBox="0 0 400 90" fill="none" aria-hidden="true">
            <g stroke="currentColor" stroke-width="1.5" stroke-linecap="round" opacity=".45">
                <path d="M0 70 H90 L115 45 H210 L235 20 H330" />
                <path d="M40 85 H150 L170 65 H280" />
            </g>
            <circle cx="330" cy="20" r="4" fill="currentColor" />
            <circle cx="280" cy="65" r="3.5" style="fill: var(--nq-sc-primary)" />
        </svg>
        <div class="nq-k-identitas">
            <div class="nq-k-pondok">{{ $namaPondok }}</div>
            <div class="nq-k-mode">{{ $perangkat->nama }} · {{ $perangkat->mode->getLabel() }}</div>
        </div>
        <div class="nq-k-jam" id="jam" aria-label="Jam">--.--</div>
    </header>

    <main class="nq-k-isi">
        <div class="nq-k-bingkai" id="bingkai" data-nq-muncul style="--i:1">
            <video id="video" playsinline muted></video>
            <div class="nq-k-oval" aria-hidden="true"></div>
        </div>

        <section class="nq-k-panel" data-nq-muncul style="--i:2" aria-live="polite">
            <p class="nq-k-petunjuk">Hadapkan wajah ke kamera atau tempelkan kartu</p>
            <p class="nq-k-petunjuk-sub">Berdiri ±50 cm dari tablet, lepas masker, dan tunggu sampai nama Anda muncul.</p>
            <ul class="nq-k-siap">
                <li id="siapKamera" data-keadaan="menunggu"><span class="nq-k-titik" aria-hidden="true"></span>Kamera<span class="nq-k-ket">Belum menyala</span></li>
                <li id="siapKartu" data-keadaan="menunggu"><span class="nq-k-titik" aria-hidden="true"></span>Kartu RFID<span class="nq-k-ket">Belum siap</span></li>
            </ul>
            <p class="nq-k-status" id="status">Menyiapkan…</p>
        </section>
    </main>
</div>

<div class="nq-k-hasil" id="hasil" role="status" aria-live="assertive">
    <div class="nq-k-ikon" aria-hidden="true">
        <span class="nq-k-cincin"></span>
        <svg data-ikon="ok" viewBox="0 0 48 48"><path d="M12 25l8 8 16-18" pathLength="1" stroke-dasharray="1" /></svg>
        <svg data-ikon="info" viewBox="0 0 48 48"><circle cx="24" cy="24" r="17" /><path d="M24 22v11M24 15.5v.5" /></svg>
        <svg data-ikon="gagal" viewBox="0 0 48 48"><path d="M15 15l18 18M33 15L15 33" /></svg>
    </div>
    <div>
        <p class="nq-k-judul" data-judul></p>
        <p class="nq-k-sub" data-sub></p>
    </div>
</div>

<div class="nq-k-mulai" id="mulai">
    <canvas class="nq-k-latar" data-nq-latar data-nq-kepadatan="1" aria-hidden="true"></canvas>
    <div class="nq-k-mulai-kotak">
        <svg class="nq-k-bintang" viewBox="0 0 120 120" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
            <g transform="translate(60 60)">
                <rect class="nq-k-garis" x="-34" y="-34" width="68" height="68" pathLength="1" />
                <rect class="nq-k-garis" x="-34" y="-34" width="68" height="68" transform="rotate(45)" pathLength="1" />
                <circle class="nq-k-aksen" r="14" />
            </g>
        </svg>
        <h1>{{ $namaPondok }}</h1>
        <p>{{ $perangkat->nama }} · {{ $perangkat->mode->getLabel() }}. Izinkan kamera bila diminta; kartu RFID tetap bisa dipakai tanpa kamera.</p>
        <button type="button" class="nq-k-tombol" id="tombolMulai">Mulai kiosk</button>
    </div>
</div>
<input id="rfid" type="text" autocomplete="off" inputmode="none" aria-label="Pembaca kartu">
<script src="{{ asset('js/nuqth/wajah.js') }}"></script>
<script nonce="{{ Vite::cspNonce() }}">
(function () {
    'use strict';
    const URL_FACE_API = @js($urlFaceApi), URL_MODEL = @js($urlModel);
    const URL_WAJAH = @js(url('/kiosk/wajah')), URL_TEMPEL = @js(url('/kiosk/tempel')), URL_PING = @js(url('/kiosk/ping'));
    const video = document.getElementById('video'), hasilEl = document.getElementById('hasil'), statusEl = document.getElementById('status');
    const rfid = document.getElementById('rfid');
    let sibuk = false, jedaSampai = 0, timerHasil = null;

    function jam() { const d = new Date(); document.getElementById('jam').textContent = String(d.getHours()).padStart(2, '0') + '.' + String(d.getMinutes()).padStart(2, '0'); }
    setInterval(jam, 5000); jam();

    function tampil(jenis, judul, sub) {
        if (window.NqKiosk) { window.NqKiosk.tampil(jenis, judul, sub); }
        else {
            hasilEl.dataset.jenis = jenis;
            hasilEl.querySelector('[data-judul]').textContent = judul;
            hasilEl.querySelector('[data-sub]').textContent = sub || '';
            hasilEl.classList.add('tampil');
            clearTimeout(timerHasil);
            timerHasil = setTimeout(function () { hasilEl.classList.remove('tampil'); }, 3000);
        }
        if (jenis === 'ok' && navigator.vibrate) { navigator.vibrate(80); }
    }

    // Penanda kesiapan (ikon + teks, bukan warna saja).
    function siap(id, keadaan, ket) {
        const el = document.getElementById(id);
        el.dataset.keadaan = keadaan;
        el.querySelector('.nq-k-ket').textContent = ket;
        if (id === 'siapKamera') { document.getElementById('bingkai').dataset.keadaan = keadaan; }
    }

    async function kirim(url, isi) {
        const r = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(isi),
        });
        if (r.status === 401) { statusEl.textContent = 'Tablet tidak lagi terdaftar. Minta tautan aktivasi baru.'; throw new Error('401'); }
        const j = await r.json().catch(function () { return {}; });
        const d = j.data || {};
        if (d.berhasil) { tampil('ok', d.nama || 'Tercatat', d.pesan); }
        else if (d.hasil === 'sudah_tercatat') { tampil('info', d.nama || 'Sudah tercatat', d.pesan); }
        else { tampil('gagal', d.pesan || j.message || 'Tidak berhasil', d.nama || ''); }
        return d;
    }

    async function pindai() {
        if (!sibuk && Date.now() > jedaSampai && document.visibilityState === 'visible') {
            sibuk = true;
            try {
                const d = await NqWajah.deskriptor(video);
                if (d) { await kirim(URL_WAJAH, { embedding: d.deskriptor }); jedaSampai = Date.now() + 3500; }
            } catch (e) { jedaSampai = Date.now() + 3000; }
            finally { sibuk = false; }
        }
        setTimeout(pindai, 400);
    }

    // Pembaca RFID USB bekerja seperti keyboard: mengetik UID lalu Enter.
    function fokusRfid() { if (document.activeElement !== rfid) { rfid.focus({ preventScroll: true }); } }
    rfid.addEventListener('keydown', async function (e) {
        if (e.key !== 'Enter') { return; }
        e.preventDefault();
        const uid = rfid.value.trim(); rfid.value = '';
        if (uid.length >= 4) { try { await kirim(URL_TEMPEL, { uid: uid }); } catch (err) { /* sudah ditampilkan */ } }
    });
    rfid.addEventListener('blur', function () { setTimeout(fokusRfid, 50); });
    document.addEventListener('click', fokusRfid);

    async function mulai() {
        document.getElementById('mulai').style.display = 'none';
        fokusRfid();
        siap('siapKartu', 'siap', 'Siap ditempel');
        try { document.documentElement.requestFullscreen && await document.documentElement.requestFullscreen(); } catch (e) { /* opsional */ }
        try {
            statusEl.textContent = 'Menyalakan kamera…';
            siap('siapKamera', 'memuat', 'Menyalakan…');
            await NqWajah.kamera(video, 'user');
            statusEl.textContent = 'Memuat pengenal wajah…';
            siap('siapKamera', 'memuat', 'Memuat pengenal…');
            await NqWajah.muat(URL_FACE_API, URL_MODEL);
            statusEl.textContent = 'Siap';
            siap('siapKamera', 'siap', 'Siap memindai');
            pindai();
        } catch (e) {
            statusEl.textContent = (e.message || 'Kamera tidak tersedia') + ' — kartu RFID tetap bisa dipakai.';
            siap('siapKamera', 'gagal', 'Tidak tersedia');
        }
    }
    document.getElementById('tombolMulai').addEventListener('click', mulai);

    // Ping tiap 5 menit agar admin melihat "terakhir terhubung".
    function ping() { fetch(URL_PING, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).catch(function () {}); }
    ping(); setInterval(ping, 300000);
})();
</script>
</body>
</html>
