<?php

namespace App\Enums;

use App\Models\Pegawai;
use App\Models\Santri;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;

/** Pemilik wajah/kartu/absen perangkat: santri atau pegawai (ustadz/tendik). */
enum JenisOrang: string implements HasLabel
{
    case Santri = 'santri';
    case Pegawai = 'pegawai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Santri => istilah('santri'),
            self::Pegawai => 'Pegawai',
        };
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Santri => Santri::class,
            self::Pegawai => Pegawai::class,
        };
    }

    /** Model pemilik (tanpa cakupan; hak diperiksa pemanggil). */
    public function cari(int $id): Santri|Pegawai|null
    {
        /** @var Santri|Pegawai|null */
        return $this->model()::query()->withoutGlobalScopes()->whereNull('deleted_at')->find($id);
    }
}
