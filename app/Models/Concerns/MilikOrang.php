<?php

namespace App\Models\Concerns;

use App\Enums\JenisOrang;
use App\Models\Pegawai;
use App\Models\Santri;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris milik santri ATAU pegawai lewat kolom `<awalan>_type` (santri|pegawai) + `<awalan>_id`.
 * Sengaja tanpa morph map agar `subject_type` audit model lain tidak berubah.
 *
 * @mixin Model
 */
trait MilikOrang
{
    abstract protected static function awalanOrang(): string;

    public function jenisOrang(): ?JenisOrang
    {
        $nilai = $this->getAttribute(static::awalanOrang().'_type');

        return $nilai instanceof JenisOrang ? $nilai : JenisOrang::tryFrom((string) $nilai);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, static::awalanOrang().'_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, static::awalanOrang().'_id')->withoutGlobalScopes()->with('user');
    }

    public function orang(): Santri|Pegawai|null
    {
        return match ($this->jenisOrang()) {
            JenisOrang::Santri => $this->santri,
            JenisOrang::Pegawai => $this->pegawai,
            null => null,
        };
    }

    public function namaOrang(): string
    {
        $orang = $this->orang();

        return match (true) {
            $orang instanceof Santri => $orang->nama,
            $orang instanceof Pegawai => $orang->nama(),
            default => '—',
        };
    }
}
