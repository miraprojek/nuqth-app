<?php

use App\Models\SpmbGelombang;
use App\Models\Unit;
use App\Queries\Publik\BerandaPublik;
use App\Support\FeatureFlags;

/*
| Beranda senada nuqth-web (D-250) — status SPMB di beranda dinilai per gelombang memakai unit miliknya, sehingga
| gelombang yang terbuka di satu unit tidak ikut hilang ketika modul dimatikan global atau di unit lain.
*/

/** @param array<string, mixed> $ubah */
function gelombangBeranda(Unit $unit, string $nama, array $ubah = []): SpmbGelombang
{
    return SpmbGelombang::query()->create([
        'unit_id' => $unit->id, 'nama' => $nama, 'buka' => today()->subDay(), 'tutup' => today()->addMonth(), 'is_aktif' => true, ...$ubah,
    ]);
}

/** @return list<string>|null */
function namaSpmbBeranda(): ?array
{
    $spmb = BerandaPublik::spmb();

    return $spmb === null ? null : array_column($spmb, 'nama');
}

beforeEach(function () {
    $this->a = unit('TMI');
    $this->b = unit('SMP', 'smp');
    $this->flag = app(FeatureFlags::class);
});

it('menyaring gelombang per unit sesuai modul global dan modul unit', function (?bool $global, ?bool $unitA, ?bool $unitB, ?array $harapan) {
    gelombangBeranda($this->a, 'Gelombang A');
    gelombangBeranda($this->b, 'Gelombang B');

    foreach ([[$global, null], [$unitA, $this->a->id], [$unitB, $this->b->id]] as [$nilai, $unitId]) {
        if ($nilai !== null) {
            $this->flag->set('spmb', $nilai, $unitId);
        }
    }

    expect(namaSpmbBeranda())->toBe($harapan);
})->with([
    'tanpa pengaturan (bawaan nyala)' => [null, null, null, ['Gelombang A', 'Gelombang B']],
    'global nyala' => [true, null, null, ['Gelombang A', 'Gelombang B']],
    'global mati, unit A nyala' => [false, true, null, ['Gelombang A']],
    'global nyala, unit A mati' => [true, false, null, ['Gelombang B']],
    'semua mati' => [false, null, null, null],
    'global mati, unit B mati' => [false, null, false, null],
]);

it('membedakan modul nyala tanpa gelombang dari modul mati', function () {
    gelombangBeranda($this->a, 'Sudah lewat', ['buka' => today()->subMonths(2), 'tutup' => today()->subMonth()]);
    gelombangBeranda($this->a, 'Nonaktif', ['is_aktif' => false]);

    expect(BerandaPublik::spmb())->toBe([]);

    // Gelombang terbuka milik unit yang modulnya mati tidak boleh dihitung.
    gelombangBeranda($this->b, 'Gelombang B');
    $this->flag->set('spmb', false, $this->b->id);
    expect(BerandaPublik::spmb())->toBe([]);
});

it('mengabaikan gelombang milik unit yang sudah dihapus dan menyertakan nama unit', function () {
    gelombangBeranda($this->a, 'Gelombang A');
    $g = gelombangBeranda($this->b, 'Gelombang B', ['tutup' => today()]);
    $this->a->delete();

    expect(BerandaPublik::spmb())->toBe([
        ['id' => $g->id, 'nama' => 'Gelombang B', 'unit' => 'Unit SMP', 'tutup' => today()->toDateString()],
    ])->and(BerandaPublik::unit())->toBe([$this->b->id => 'Unit SMP']);
});
