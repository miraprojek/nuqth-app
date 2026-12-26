<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#062B28">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $perangkat->nama }} · Buku Tamu</title>
    <x-nq.ikon-tab />
    @vite(['resources/css/kiosk.css', 'resources/js/layanan-kiosk.js'])
</head>
<body class="nq-k" data-nq-layar="tamu" data-kirim="{{ route('buku-tamu.kiosk.catat') }}">
<div class="nq-k-layar">
    <header class="nq-k-kepala">
        <div class="nq-k-identitas">
            <div class="nq-k-pondok">{{ $namaPondok }}</div>
            <div class="nq-k-mode">{{ $perangkat->nama }} · Buku Tamu</div>
        </div>
        <div class="nq-k-jam" id="jam" aria-label="Jam">--.--</div>
    </header>

    <main class="nq-tamu">
        <h1>Ahlan wa sahlan</h1>
        <p class="nq-tamu-sub">Silakan isi buku tamu. Data Anda hanya dipakai untuk keperluan kunjungan ini.</p>
        <form id="formTamu" class="nq-tamu-form" autocomplete="off">
            <label>Nama lengkap<input name="nama" required maxlength="150"></label>
            <label>Asal / instansi<input name="instansi" maxlength="150"></label>
            <label>Nomor WhatsApp (opsional)<input name="phone" inputmode="numeric" pattern="62[0-9]{8,13}" placeholder="62812…"></label>
            <label>Jumlah orang<input name="jumlah_orang" type="number" min="1" max="100" value="1"></label>
            <label class="nq-tamu-lebar">Keperluan<input name="keperluan" required maxlength="255" placeholder="Mis. menjenguk santri, rapat, antar barang"></label>
            <label class="nq-tamu-lebar">Ingin bertemu (opsional)<input name="bertemu" maxlength="150"></label>
            <button type="submit" class="nq-k-tombol nq-tamu-lebar">Simpan</button>
        </form>
        <p class="nq-tamu-pesan" id="pesan" role="status" aria-live="polite"></p>
    </main>
</div>
</body>
</html>
