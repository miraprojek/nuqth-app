<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Checkers\WorkChecker;
use App\Kinerja\PegawaiAktor;
use App\Support\FeatureFlags;
use Illuminate\Support\Facades\Schema;

/**
 * Bawaan bersama checker: berlaku bila Actor memegang salah satu izin(), modul() aktif, dan tabel() sudah ada
 * (checker modul fase berikutnya — mis. SPMB — otomatis tersembunyi sampai tabelnya dibuat).
 */
abstract class CheckerDasar implements WorkChecker
{
    /** @return list<string> salah satu cukup */
    abstract protected function izin(): array;

    protected function modul(): ?string
    {
        return null;
    }

    protected function tabel(): ?string
    {
        return null;
    }

    public function roles(): array
    {
        return [];
    }

    public function berlakuUntuk(Actor $actor): bool
    {
        if (($modul = $this->modul()) !== null && ! app(FeatureFlags::class)->enabled($modul)) {
            return false;
        }

        if (($tabel = $this->tabel()) !== null && ! Schema::hasTable($tabel)) {
            return false;
        }

        foreach ($this->izin() as $izin) {
            if ($actor->can($izin)) {
                return true;
            }
        }

        return false;
    }

    /** id pegawai milik Actor (null bila bukan pegawai). */
    protected static function pegawaiId(Actor $actor): ?int
    {
        return PegawaiAktor::id($actor);
    }
}
