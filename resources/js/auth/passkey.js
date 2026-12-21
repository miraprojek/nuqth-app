/*
 * Sidik jari / wajah (WebAuthn) — Tahap 12A, D-133. Dipanggil lewat window.nqPasskey(aksi, opsi).
 * Server memverifikasi semuanya; modul ini hanya menjembatani peramban ↔ endpoint JSON.
 */
import { WebAuthnAbortService, browserSupportsWebAuthn, startAuthentication, startRegistration } from '@simplewebauthn/browser';

// Sebagian peramban/WebView tanpa autentikator tidak pernah menjawab; batalkan sendiri agar tombol tidak tertahan.
const BATAS_MS = 75000;

async function denganBatas(janji) {
    const pengatur = setTimeout(() => WebAuthnAbortService.cancelCeremony(), BATAS_MS);
    try {
        return await janji;
    } finally {
        clearTimeout(pengatur);
    }
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function kirim(url, isi = {}) {
    const respons = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(isi),
    });
    const data = await respons.json().catch(() => ({}));
    if (!respons.ok) {
        throw new Error(data.message || 'Permintaan gagal. Coba lagi.');
    }
    return data;
}

function alasanTidakDidukung() {
    if (!window.isSecureContext) {
        return 'Sidik jari/wajah hanya bisa dipakai lewat HTTPS (atau localhost saat pengembangan).';
    }
    if (!browserSupportsWebAuthn()) {
        return 'Peramban ini belum mendukung sidik jari/wajah (passkey). Gunakan kata sandi atau kode email.';
    }
    return null;
}

function pesanBatal(galat) {
    return ['NotAllowedError', 'AbortError'].includes(galat?.name)
        ? 'Verifikasi dibatalkan atau waktu habis.'
        : 'Perangkat tidak dapat memverifikasi. Coba lagi.';
}

export async function masuk({ opsiUrl, masukUrl }) {
    const alasan = alasanTidakDidukung();
    if (alasan) {
        throw new Error(alasan);
    }
    const { opsi } = await kirim(opsiUrl);
    let jawaban;
    try {
        jawaban = await denganBatas(startAuthentication({ optionsJSON: opsi }));
    } catch (galat) {
        throw new Error(pesanBatal(galat));
    }
    const hasil = await kirim(masukUrl, { passkey: JSON.stringify(jawaban) });
    window.location.assign(hasil.redirect);
}

export async function daftar({ opsiUrl, simpanUrl, nama }) {
    const alasan = alasanTidakDidukung();
    if (alasan) {
        throw new Error(alasan);
    }
    const { opsi } = await kirim(opsiUrl);
    let jawaban;
    try {
        jawaban = await denganBatas(startRegistration({ optionsJSON: opsi }));
    } catch (galat) {
        throw new Error(galat?.name === 'InvalidStateError' ? 'Perangkat ini sudah terdaftar.' : pesanBatal(galat));
    }
    await kirim(simpanUrl, { passkey: JSON.stringify(jawaban), nama });
    window.location.reload();
}
