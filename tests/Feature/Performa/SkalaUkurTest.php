<?php

use App\Support\Skala\SkenarioSkala;

/** `skala:ukur` (D-245): ditolak di luar bench, dan persentilnya memakai nilai yang benar-benar terukur. */
it('menolak berjalan di luar nuqth_bench', function (): void {
    $this->artisan('skala:ukur')->expectsOutputToContain('nuqth_bench')->assertFailed();
});

it('menghitung persentil peringkat terdekat', function (array $ms, int $p, float $harap): void {
    expect(SkenarioSkala::persentil($ms, $p))->toBe($harap);
})->with([
    'p95 dari 20 = nilai ke-19' => [array_map(floatval(...), range(20, 1)), 95, 19.0],
    'p50 dari 20 = nilai ke-10' => [array_map(floatval(...), range(1, 20)), 50, 10.0],
    'satu nilai' => [[7.5], 95, 7.5],
    'tiga nilai, p95 = terbesar' => [[3.0, 9.0, 1.0], 95, 9.0],
]);
