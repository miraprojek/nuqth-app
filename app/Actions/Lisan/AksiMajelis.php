<?php

namespace App\Actions\Lisan;

use App\Actions\Action;
use App\Actions\Ujian\AksesEvent;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\PeranPenguji;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Support\Lisan\NilaiLisan;
use Illuminate\Validation\ValidationException;

/**
 * Dasar Action pelaksanaan majelis lisan (Tahap 12C-2, D-158): boleh oleh penguji pos itu pada tanggalnya (pegawai
 * atau santri senior, tanpa akses panel) atau pemegang `ujian_lisan.kelola` di unit event. Majelis dibaca dari
 * `ujian_lisan_giliran_id` atau `ujian_lisan_majelis_id`.
 */
abstract class AksiMajelis extends Action
{
    use AksesEvent;

    /** Hanya ketua penguji (atau panitia) yang boleh. */
    protected bool $khususKetua = false;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $majelis = self::majelis($input);

        if ($majelis === null) {
            return $actor->isSystem() || $actor->can('ujian_lisan.view') || $actor->user() !== null;
        }

        if ($actor->isSystem() || ($actor->can('ujian_lisan.kelola') && $this->bolehEvent($actor, self::event($majelis->ujian_event_id)))) {
            return true;
        }

        $penguji = NilaiLisan::penguji($actor, $majelis);

        return $penguji !== null && (! $this->khususKetua || $penguji->peran === PeranPenguji::Ketua);
    }

    /** @param  array<string, mixed>  $input */
    protected static function majelis(array $input): ?UjianLisanMajelis
    {
        if (isset($input['ujian_lisan_giliran_id']) && is_numeric($input['ujian_lisan_giliran_id'])) {
            return UjianLisanGiliran::query()->find((int) $input['ujian_lisan_giliran_id'])?->majelis;
        }

        return is_numeric($input['ujian_lisan_majelis_id'] ?? null) ? UjianLisanMajelis::query()->find((int) $input['ujian_lisan_majelis_id']) : null;
    }

    protected static function pastikanTerbuka(UjianLisanMajelis $m): void
    {
        if ($m->final_pada !== null) {
            throw ValidationException::withMessages(['ujian_lisan_majelis_id' => 'Majelis sudah difinalkan.']);
        }

        self::pastikanBelumSelesai($m->event, 'ujian_lisan_majelis_id');
    }
}
