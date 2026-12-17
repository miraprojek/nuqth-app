<?php

namespace App\Filament\Support;

/**
 * Ikon garis SVG (viewBox 24, stroke currentColor) bersama untuk Akses Cepat Ringkasan & kapsul navigasi bawah (UI v2).
 * Hanya path statis milik aplikasi — aman dirender {!! !!}.
 */
final class IkonGaris
{
    public const PETA = [
        'beranda' => '<path d="M3.5 10.5 12 4l8.5 6.5V20a1 1 0 0 1-1 1h-5v-6h-5v6h-5a1 1 0 0 1-1-1z"/>',
        'absen' => '<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M9 3v3M15 3v3M8.5 13.5l2.3 2.3 4.7-5"/>',
        'jurnal' => '<path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5zM5 19.5A1.5 1.5 0 0 0 6.5 21H19M9 7.5h6M9 11h4"/>',
        'wajah' => '<path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><circle cx="9.5" cy="10.5" r=".6"/><circle cx="14.5" cy="10.5" r=".6"/><path d="M9.5 15c1.4 1 3.6 1 5 0"/>',
        'tahfidz' => '<path d="M12 6.5C10 5 7 4.5 4 5v13c3-.5 6 0 8 1.5 2-1.5 5-2 8-1.5V5c-3-.5-6 0-8 1.5zM12 6.5v13"/>',
        'nilai' => '<path d="M4 20h16"/><path d="M6.5 16.5v-5M11 16.5V7.5M15.5 16.5v-3M20 16.5V9"/>',
        'keuangan' => '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18M16.5 14.5h1.5"/>',
        'santri' => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'sarpras' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.2L4 16.8V20h3.2l5.3-5.3a4 4 0 0 0 5.2-5.4l-2.4 2.4-2.3-.6-.6-2.3z"/>',
        'mutu' => '<g transform="translate(12 12)"><rect x="-6" y="-6" width="12" height="12"/><rect x="-6" y="-6" width="12" height="12" transform="rotate(45)"/></g>',
        'izin' => '<path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M14 3v5h5M9 13h6M9 16.5h4"/>',
        'kelas' => '<path d="M3 10.5 12 5l9 5.5M5 10v8.5h14V10"/><path d="M10 18.5v-4h4v4"/>',
        'lokasi' => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'laporan' => '<path d="M4 20h16M7 16V10M12 16V6M17 16v-4"/>',
        'kas' => '<path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18v4"/><rect x="4" y="7.5" width="16.5" height="11.5" rx="2.5"/><path d="M16 13.25h1.5"/>',
        'transfer' => '<path d="M5 8h13l-3.5-3.5M19 16H6l3.5 3.5"/>',
        'tagihan' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'cari' => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.4-4.4"/>',
        'notifikasi' => '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>',
        'lainnya' => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
        // Fase 10 — portal & publik.
        'kamar' => '<path d="M3 19v-8.5A2.5 2.5 0 0 1 5.5 8h13a2.5 2.5 0 0 1 2.5 2.5V19M3 15h18M7 8V5.5h10V8"/>',
        'gedung' => '<path d="M4 21V9l8-5 8 5v12M4 21h16"/><path d="M9 21v-6h6v6M8 11.5h.01M16 11.5h.01"/>',
        'kalender' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16M8.5 14h2M13.5 14h2M8.5 17.5h2"/>',
        'pesan' => '<path d="M5 5.5h14A1.5 1.5 0 0 1 20.5 7v8.5A1.5 1.5 0 0 1 19 17h-8l-4.5 3.5V17H5a1.5 1.5 0 0 1-1.5-1.5V7A1.5 1.5 0 0 1 5 5.5z"/><path d="M8 10h8M8 13h5"/>',
        'profil' => '<circle cx="12" cy="9" r="3.5"/><path d="M5.5 19.5a7 7 0 0 1 13 0"/><circle cx="12" cy="12" r="9"/>',
        'ai' => '<path d="M12 3.5 13.8 9l5.7 1.8-5.7 1.8L12 18l-1.8-5.4L4.5 10.8 10.2 9z"/><path d="M18.5 16.5l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/>',
        'jadwal' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'rapor' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13l1.5 1.5L15 11M10 18h6"/>',
        'pengumuman' => '<path d="M4 10v4l2 .5 1.5 5H10l-1.2-4.4L18 18V6l-9.2 2.6z"/><path d="M20.5 10v4"/>',
        'saldo' => '<path d="M4 8.5A2.5 2.5 0 0 1 6.5 6H17a1 1 0 0 1 1 1v2"/><rect x="4" y="9" width="16.5" height="10.5" rx="2.5"/><circle cx="16" cy="14.25" r="1.2"/>',
        'bantuan' => '<circle cx="12" cy="12" r="8.5"/><path d="M9.6 9.5a2.5 2.5 0 0 1 4.8.8c0 1.7-2.4 2.2-2.4 3.7M12 17h.01"/>',
        'program' => '<path d="M4 6.5 12 3l8 3.5-8 3.5z"/><path d="M7 8v5.5c0 1.5 2.2 3 5 3s5-1.5 5-3V8M20 6.5V12"/>',
        'galeri' => '<rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m4 17 5-4.5 3.5 3 3-2.5 4.5 4"/>',
        'berita' => '<path d="M5 4.5h11v15H6.5A1.5 1.5 0 0 1 5 18z"/><path d="M16 8h2.5a1 1 0 0 1 1 1v9a1.5 1.5 0 0 1-3 0M8 8h5M8 11.5h5M8 15h3"/>',
        'daftar' => '<path d="M15 4.5h2.5a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1h-11a1 1 0 0 1-1-1V5.5a1 1 0 0 1 1-1H9"/><rect x="9" y="3" width="6" height="3" rx="1"/><path d="M9 12.5l2 2 4-4"/>',
        'masuk' => '<path d="M14 4h4a1.5 1.5 0 0 1 1.5 1.5v13A1.5 1.5 0 0 1 18 20h-4M10 16l4-4-4-4M14 12H4"/>',
        'keluar' => '<path d="M10 20H6a1.5 1.5 0 0 1-1.5-1.5v-13A1.5 1.5 0 0 1 6 4h4M15 16l4-4-4-4M19 12H9"/>',
        'kirim' => '<path d="M20.5 3.5 10 14M20.5 3.5 14 20.5l-4-6.5-6.5-4z"/>',
        'panah' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'simpan' => '<path d="M7 3.5h10a1 1 0 0 1 1 1V21l-6-4-6 4V4.5a1 1 0 0 1 1-1z"/>',
        'telepon' => '<path d="M6.5 3.5h3l1.5 4-2 1.5a11 11 0 0 0 6 6l1.5-2 4 1.5v3a2 2 0 0 1-2 2A16 16 0 0 1 4.5 5.5a2 2 0 0 1 2-2z"/>',
        'unduh' => '<path d="M12 4v11M7.5 10.5 12 15l4.5-4.5M5 19.5h14"/>',
        'unggah' => '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5M5 19.5h14"/>',
        'tutup' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'centang' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'pengguna' => '<circle cx="9" cy="8.5" r="3.2"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0M15.5 5.5a3 3 0 0 1 0 6M17.5 19a5 5 0 0 0-2.5-4.3"/>',
    ];

    public static function svg(string $nama): string
    {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            .(self::PETA[$nama] ?? self::PETA['laporan']).'</svg>';
    }
}
