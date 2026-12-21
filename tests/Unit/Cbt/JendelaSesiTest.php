<?php

use App\Support\Cbt\JendelaSesi;

it('menghitung jendela sesi: masuk sampai batas telat, berakhir telat + durasi', function () {
    $j = JendelaSesi::susun(['2026-12-14 08:00:00', '2026-12-14 09:15:00'], 60, 15);

    expect($j[0]['batas_masuk']->format('H:i'))->toBe('08:15')
        ->and($j[0]['selesai']->format('H:i'))->toBe('09:15')
        ->and($j[1]['ke'])->toBe(2);
});

it('menolak sesi terlalu rapat atau lebih dari enam', function () {
    expect(JendelaSesi::periksa(['2026-12-14 08:00', '2026-12-14 09:15'], 60, 15))->toBeNull()
        ->and(JendelaSesi::periksa(['2026-12-14 08:00', '2026-12-14 09:14'], 60, 15))->toContain('Sesi 2')
        ->and(JendelaSesi::periksa([], 60, 15))->not->toBeNull()
        ->and(JendelaSesi::periksa(array_map(fn (int $h): string => "2026-12-1{$h} 08:00", range(1, 7)), 60, 15))->toContain('6');
});

it('selang-seling tidak bentrok, tumpang tindih bentrok', function () {
    $a = JendelaSesi::susun(['2026-12-14 08:00', '2026-12-14 10:30'], 60, 15); // 08.00–09.15, 10.30–11.45
    $selang = JendelaSesi::susun(['2026-12-14 09:15', '2026-12-14 11:45'], 60, 15);
    $tindih = JendelaSesi::susun(['2026-12-14 09:14'], 60, 15);

    expect(JendelaSesi::tumpangTindih($a, $selang))->toBeNull()
        ->and(JendelaSesi::tumpangTindih($a, $tindih)[0]['ke'])->toBe(1);
});
