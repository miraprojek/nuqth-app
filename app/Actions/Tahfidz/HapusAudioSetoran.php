<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SetoranAudio;
use App\Support\Tahfidz\AksesAudio;

/** Menghapus rekaman setoran dari aplikasi (soft delete; berkas tetap di disk privat sebagai jejak, D-201). R2. */
final class HapusAudioSetoran extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus rekaman setoran';
    }

    public function permission(): string
    {
        return 'tahfidz.rekam';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = SetoranAudio::query()->withoutGlobalScope('unit')->find(self::id($input, 'audio_id'))?->setoran;

        return ! $actor->isAgent() && parent::authorize($actor, $input) && ($s === null || AksesAudio::bolehRekam($actor, $s));
    }

    public function rules(array $input): array
    {
        return [
            'audio_id' => ['required', 'integer', 'exists:setoran_audio,id,deleted_at,NULL'],
            'alasan' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $a = SetoranAudio::query()->withoutGlobalScope('unit')->findOrFail((int) $input['audio_id']);
        $a->update(['alasan_hapus' => trim((string) $input['alasan'])]);
        $a->delete();

        return ActionResult::ok(subject: $a, before: ['setoran_id' => $a->setoran_hafalan_id, 'sha256' => $a->sha256], after: ['dihapus' => true, 'alasan' => $a->alasan_hapus], message: 'Rekaman setoran dihapus.');
    }
}
