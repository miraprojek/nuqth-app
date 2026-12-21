<?php

namespace App\Actions\Ujian;

use App\Agent\Actor;
use App\Enums\StatusEvent;
use App\Models\UjianEvent;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/** Cakupan event ujian: staf berizin di unit penyelenggara. */
trait AksesEvent
{
    protected static function event(mixed $id): ?UjianEvent
    {
        return is_numeric($id) ? UjianEvent::query()->withoutGlobalScopes()->whereNull('deleted_at')->find((int) $id) : null;
    }

    /** Event kosong dibiarkan lolos agar validasi `exists` yang menolak. */
    protected function bolehEvent(Actor $actor, ?UjianEvent $event): bool
    {
        return $event === null || AksesUnit::boleh($actor, $event->unit_id);
    }

    protected static function eventAda(): Exists
    {
        return Rule::exists('ujian_event', 'id')->whereNull('deleted_at');
    }

    protected static function pastikanBelumSelesai(UjianEvent $event, string $kunci = 'ujian_event_id'): void
    {
        if (in_array($event->status, [StatusEvent::Selesai, StatusEvent::Arsip], true)) {
            throw ValidationException::withMessages([$kunci => "Event berstatus {$event->status->getLabel()} tidak dapat diubah."]);
        }
    }

    protected static function pastikanBisaDisusun(UjianEvent $event, string $kunci = 'ujian_event_id'): void
    {
        if (! $event->status->bisaDisusun()) {
            throw ValidationException::withMessages([$kunci => "Event berstatus {$event->status->getLabel()} tidak dapat disusun ulang. Kembalikan ke Persiapan dulu."]);
        }
    }
}
