<?php

use App\Models\FeatureFlag;
use App\Support\FeatureFlags;

beforeEach(function () {
    $this->flags = app(FeatureFlags::class);
});

it('memakai default dari config bila belum ada baris', function () {
    expect($this->flags->enabled('spmb'))->toBeTrue()
        ->and($this->flags->enabled('bos'))->toBeFalse();
});

it('baris global menimpa default', function () {
    $this->flags->set('bos', true);

    expect($this->flags->enabled('bos'))->toBeTrue()
        ->and($this->flags->enabled('bos', unitId: 3))->toBeTrue();
});

it('baris unit menimpa baris global', function () {
    $tmi = unit();
    $this->flags->set('koperasi', true);
    $this->flags->set('koperasi', false, unitId: $tmi->id);

    expect($this->flags->enabled('koperasi'))->toBeTrue()
        ->and($this->flags->enabled('koperasi', unitId: $tmi->id))->toBeFalse()
        ->and($this->flags->enabled('koperasi', unitId: $tmi->id + 1))->toBeTrue(); // unit lain (id tetap seperti 5 bisa bertabrakan saat paralel)
});

it('tidak membuat baris ganda untuk modul global yang sama', function () {
    $this->flags->set('anbk', true);
    $this->flags->set('anbk', false);

    expect(FeatureFlag::where('key', 'anbk')->whereNull('unit_id')->count())->toBe(1)
        ->and($this->flags->enabled('anbk'))->toBeFalse();
});

it('membaca ulang dari DB setelah cache di-flush', function () {
    expect($this->flags->enabled('dapur'))->toBeFalse();

    FeatureFlag::create(['key' => 'dapur', 'enabled' => true]);
    expect($this->flags->enabled('dapur'))->toBeFalse(); // masih dari cache

    $this->flags->flush();
    expect($this->flags->enabled('dapur'))->toBeTrue();
});

it('menolak modul yang tidak dikenal', function () {
    $this->flags->enabled('modul_ngawur');
})->throws(InvalidArgumentException::class);

it('mengembalikan status semua modul', function () {
    expect($this->flags->all())
        ->toHaveKeys(array_keys(config('nuqth.modules')))
        ->each->toBeBool();
});
