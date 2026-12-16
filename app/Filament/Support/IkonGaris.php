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
    ];

    public static function svg(string $nama): string
    {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            .(self::PETA[$nama] ?? self::PETA['laporan']).'</svg>';
    }
}
