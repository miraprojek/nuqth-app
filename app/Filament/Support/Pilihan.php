<?php

namespace App\Filament\Support;

use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\User;
use App\Support\AksesUnit;
use App\Support\Peran;
use Filament\Forms\Components\Select;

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

    /** Unit pemilik data organisasi: kosong = tingkat pondok, hanya untuk pengguna dengan akses semua unit (D-219). */
    public static function penerbit(): Select
    {
        $semua = fn (): bool => AksesUnit::ids(Aksi::actor()) === null;

        return Select::make('unit_id')->label('Unit')->options(fn (): array => self::unit())->placeholder(fn (): string => $semua() ? 'Pondok' : 'Pilih unit')->required(fn (): bool => ! $semua());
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
    public static function kelas(?int $unitId = null, bool $hanyaTaAktif = true, ?TipeRombel $tipe = null): array
    {
        return Kelas::query()
            ->with(['unit', 'tahunAjaran'])
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($hanyaTaAktif, fn ($q) => $q->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)))
            ->when($tipe !== null, fn ($q) => $q->where('tipe_rombel', $tipe->value))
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

    /**
     * Select santri aktif dengan pencarian nama/NIS (cakupan unit & kelas pengguna lewat global scope).
     * $banyak = pilih beberapa santri.
     */
    public static function santri(string $nama = 'santri_id', bool $banyak = false, ?string $label = null): Select
    {
        $teks = fn (Santri $s): string => "{$s->nis} — {$s->nama}".($s->kelas ? " ({$s->kelas->nama})" : '');
        $cari = fn (string $search): array => Santri::query()->with('kelas')
            ->where('status', StatusSantri::Aktif->value)
            ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
            ->orderBy('nama')->limit(30)->get()->mapWithKeys(fn (Santri $s): array => [$s->id => $teks($s)])->all();

        $select = Select::make($nama)->label($label ?? istilah('santri'))->searchable()->getSearchResultsUsing($cari);

        if ($banyak) {
            return $select->multiple()
                ->getOptionLabelsUsing(fn (array $values): array => Santri::query()->with('kelas')->whereIn('id', $values)->get()
                    ->mapWithKeys(fn (Santri $s): array => [$s->id => $teks($s)])->all());
        }

        return $select->getOptionLabelUsing(fn (mixed $value): ?string => ($s = Santri::query()->with('kelas')->find($value)) ? $teks($s) : null);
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

    /** Pengguna aktif sebagai Select berpencarian (tanpa memuat semua akun). */
    public static function pengguna(string $nama, string $label, bool $banyak = false): Select
    {
        $select = Select::make($nama)->label($label)->searchable()
            ->getSearchResultsUsing(fn (string $cari): array => User::query()->where('status', User::STATUS_AKTIF)
                ->where('name', 'like', '%'.$cari.'%')->orderBy('name')->limit(30)->pluck('name', 'id')->all());

        return $banyak
            ? $select->multiple()->getOptionLabelsUsing(fn (array $values): array => User::query()->whereIn('id', $values)->pluck('name', 'id')->all())
            : $select->getOptionLabelUsing(fn (mixed $value): ?string => User::query()->whereKey($value)->value('name'));
    }

    /** @return array<string, string> slug peran => label (istilah dari pengaturan) */
    public static function peran(): array
    {
        return collect(array_keys(Peran::bawaan()))->mapWithKeys(fn (string $slug): array => [$slug => Peran::label($slug)])->all();
    }
}
