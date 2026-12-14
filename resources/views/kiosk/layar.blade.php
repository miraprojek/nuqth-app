<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ $perangkat->nama }} · Kiosk</title>
    <style>
        * { box-sizing:border-box; }
        html, body { margin:0; height:100%; background:#0f172a; color:#e2e8f0; font-family:system-ui,-apple-system,"Segoe UI",sans-serif; overflow:hidden; -webkit-tap-highlight-color:transparent; }
        .layar { height:100dvh; display:grid; grid-template-rows:auto 1fr auto; gap:1rem; padding:1rem 1.25rem; }
        header { display:flex; justify-content:space-between; align-items:center; gap:1rem; }
        header .pondok { font-weight:700; font-size:1.1rem; }
        header .mode { color:#94a3b8; font-size:.9rem; }
        .jam { font-variant-numeric:tabular-nums; font-size:2rem; font-weight:700; }
        .kamera { position:relative; display:flex; align-items:center; justify-content:center; min-height:0; }
        video { max-width:100%; max-height:100%; border-radius:1.25rem; transform:scaleX(-1); background:#000; }
        .oval { position:absolute; width:min(45vh, 60vw); height:min(60vh, 80vw); border:4px dashed rgba(255,255,255,.55); border-radius:50%; pointer-events:none; }
        .hasil { position:absolute; inset:auto 0 1rem 0; margin:auto; width:min(32rem, 92%); padding:1.1rem 1.25rem; border-radius:1rem; text-align:center; font-size:1.35rem; font-weight:700; opacity:0; transform:translateY(1rem); transition:opacity .2s, transform .2s; }
        .hasil.tampil { opacity:1; transform:none; }
        .hasil.ok { background:#065f46; color:#ecfdf5; } .hasil.info { background:#334155; } .hasil.gagal { background:#991b1b; color:#fef2f2; }
        .hasil small { display:block; font-size:.95rem; font-weight:500; opacity:.9; margin-top:.25rem; }
        footer { color:#94a3b8; font-size:.9rem; display:flex; justify-content:space-between; gap:1rem; }
        #rfid { position:absolute; left:-9999px; opacity:0; }
        .mulai { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; background:#0f172a; z-index:5; }
        .mulai button { font-size:1.25rem; padding:1rem 2rem; border-radius:999px; border:0; background:#10b981; color:#fff; font-weight:700; }
    </style>
</head>
<body>
<div class="layar">
    <header>
        <div>
            <div class="pondok">{{ $namaPondok }}</div>
            <div class="mode">{{ $perangkat->nama }} · {{ $perangkat->mode->getLabel() }}</div>
        </div>
        <div class="jam" id="jam">--.--</div>
    </header>

    <div class="kamera">
        <video id="video" playsinline muted></video>
        <div class="oval"></div>
        <div class="hasil" id="hasil"></div>
        <div class="mulai" id="mulai"><button type="button" id="tombolMulai">Mulai kiosk</button></div>
    </div>

    <footer>
        <span id="status">Menyiapkan…</span>
        <span>Hadapkan wajah ke kamera atau tempelkan kartu</span>
    </footer>
</div>
<input id="rfid" type="text" autocomplete="off" inputmode="none" aria-label="Pembaca kartu">

<script src="{{ asset('js/nuqth/wajah.js') }}"></script>
<script>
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
        hasilEl.className = 'hasil tampil ' + jenis;
        hasilEl.innerHTML = '';
        hasilEl.append(document.createTextNode(judul));
        if (sub) { const s = document.createElement('small'); s.textContent = sub; hasilEl.append(s); }
        clearTimeout(timerHasil);
        timerHasil = setTimeout(function () { hasilEl.className = 'hasil'; }, 3000);
        if (jenis === 'ok' && navigator.vibrate) { navigator.vibrate(80); }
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
        if (d.berhasil) { tampil('ok', '✓ ' + (d.nama || ''), d.pesan); }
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
        try { document.documentElement.requestFullscreen && await document.documentElement.requestFullscreen(); } catch (e) { /* opsional */ }
        try {
            statusEl.textContent = 'Menyalakan kamera…';
            await NqWajah.kamera(video, 'user');
            statusEl.textContent = 'Memuat pengenal wajah…';
            await NqWajah.muat(URL_FACE_API, URL_MODEL);
            statusEl.textContent = 'Siap';
            pindai();
        } catch (e) {
            statusEl.textContent = (e.message || 'Kamera tidak tersedia') + ' — kartu RFID tetap bisa dipakai.';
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
