<?php

namespace App\Filament\Support;

use App\Accounting\Rupiah;
use App\Enums\TipeAkun;
use App\Models\Akun;
use App\Models\TagihanJenis;
use App\Models\Vendor;
use Filament\Forms\Components\TextInput;

/**
 * Opsi pilihan & isian khusus modul keuangan (Fase 6).
 */
final class PilihanKeuangan
{
    /**
     * Akun posting aktif (bukan header), opsional disaring tipe.
     *
     * @param  list<TipeAkun>  $tipe
     * @return array<int, string>
     */
    public static function akun(array $tipe = [], bool $denganKas = true): array
    {
        return Akun::query()->where('is_header', false)->where('is_aktif', true)
            ->when($tipe !== [], fn ($q) => $q->whereIn('tipe', array_map(fn (TipeAkun $t): string => $t->value, $tipe)))
            ->when(! $denganKas, fn ($q) => $q->where('is_kas_bank', false))
            ->orderBy('kode')->get()
            ->mapWithKeys(fn (Akun $a): array => [$a->id => "{$a->kode} — {$a->nama}"])->all();
    }

    /** @return array<int, string> */
    public static function kasBank(?string $jenis = null): array
    {
        return Akun::query()->where('is_kas_bank', true)->where('is_aktif', true)->where('is_header', false)
            ->when($jenis !== null, fn ($q) => $q->where('jenis_kas', $jenis))
            ->orderBy('kode')->get()
            ->mapWithKeys(fn (Akun $a): array => [$a->id => "{$a->kode} — {$a->nama}"])->all();
    }

    /** @return array<int, string> */
    public static function header(): array
    {
        return Akun::query()->where('is_header', true)->orderBy('kode')->get()
            ->mapWithKeys(fn (Akun $a): array => [$a->id => "{$a->kode} — {$a->nama}"])->all();
    }

    /** @return array<int, string> */
    public static function jenisTagihan(?int $unitId = null): array
    {
        return TagihanJenis::query()->where('is_aktif', true)
            ->when($unitId !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('unit_id')->orWhere('unit_id', $unitId)))
            ->orderBy('kode')->get()
            ->mapWithKeys(fn (TagihanJenis $j): array => [$j->id => "{$j->nama} · ".Rupiah::format($j->nominal_bawaan)])->all();
    }

    /** @return array<int, string> */
    public static function vendor(): array
    {
        return Vendor::query()->where('is_aktif', true)->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /** Isian rupiah bulat: rata kanan, angka tabular, awalan "Rp". */
    public static function rupiah(string $nama, string $label = 'Jumlah'): TextInput
    {
        return TextInput::make($nama)->label($label)->integer()->prefix('Rp')
            ->extraInputAttributes(['class' => 'nq-angka', 'style' => 'text-align:right', 'inputmode' => 'numeric']);
    }
}
