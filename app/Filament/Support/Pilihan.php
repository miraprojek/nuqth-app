<?php

namespace App\Filament\Support;

use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\TahunAjaran;
use App\Models\Unit;

/**
 * Daftar pilihan untuk form Filament. Semua query memakai cakupan unit pengguna (global scope).
 */
final class Pilihan
{
    /** @return array<int, string> */
    public static function unit(): array
    {
        return Unit::query()->orderBy('kode')->pluck('nama', 'id')->all();
    }

    /** @return array<int, string> */
    public static function tahunAjaran(?int $unitId = null, bool $hanyaTerbuka = true): array
    {
        return TahunAjaran::query()
            ->with('unit')
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($hanyaTerbuka, fn ($q) => $q->whereNull('ditutup_pada'))
            ->orderByDesc('mulai')
            ->get()
            ->mapWithKeys(fn (TahunAjaran $ta): array => [$ta->id => $ta->nama.($unitId === null ? ' — '.$ta->unit->nama : '').($ta->is_aktif ? ' (aktif)' : '')])
            ->all();
    }

    /** @return array<int, string> */
    public static function kelas(?int $unitId = null, bool $hanyaTaAktif = true): array
    {
        return Kelas::query()
            ->with(['unit', 'tahunAjaran'])
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($hanyaTaAktif, fn ($q) => $q->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)))
            ->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama')
            ->get()
            ->mapWithKeys(fn (Kelas $k): array => [$k->id => $k->labelLengkap()])
            ->all();
    }

    /**
     * Pegawai aktif (ustadz & tendik); pengampu boleh lintas unit.
     *
     * @return array<int, string>
     */
    public static function pegawai(bool $hanyaUstadz = true): array
    {
        return Pegawai::query()
            ->with('user')
            ->where('is_aktif', true)
            ->when($hanyaUstadz, fn ($q) => $q->where('jenis', 'ustadz'))
            ->get()
            ->mapWithKeys(fn (Pegawai $p): array => [$p->id => $p->nama().($p->niy ? " ({$p->niy})" : '')])
            ->sort()
            ->all();
    }

    /** @return array<int, string> */
    public static function ruang(?int $unitId = null): array
    {
        return Ruang::query()
            ->when($unitId !== null, fn ($q) => $q->where(fn ($w) => $w->where('unit_id', $unitId)->orWhereNull('unit_id')))
            ->orderBy('kode')
            ->get()
            ->mapWithKeys(fn (Ruang $r): array => [$r->id => "{$r->kode} — {$r->nama}"])
            ->all();
    }
}
