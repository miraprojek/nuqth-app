<?php

namespace App\Actions\Lisan;

use App\Actions\Action;
use App\Actions\Ujian\AksesEvent;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEvent;
use Illuminate\Validation\ValidationException;

/**
 * Dasar Action persiapan ujian lisan (Tahap 12C-2, D-157): izin `ujian_lisan.kelola` di unit penyelenggara; setiap
 * input membawa `ujian_event_id`, dan id pos/kelompok/penguji divalidasi milik event itu. R1.
 */
abstract class AksiLisan extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function permission(): string
    {
        return 'ujian_lisan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    /** Event yang masih boleh disusun (Draf/Persiapan). */
    protected static function eventSusun(mixed $id): UjianEvent
    {
        $event = self::event($id) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event);

        return $event;
    }
}
