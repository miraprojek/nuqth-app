<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisInsiden;
use App\Enums\TingkatInsiden;
use App\Models\UjianEventPeserta;
use App\Models\UjianInsiden;
use App\Models\UjianRuangSesi;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catat atau tindak lanjuti insiden ujian (Tahap 12C-2, D-155): di ruang-sesi (pengawas ruang itu atau panitia) atau
 * tingkat event (panitia). Kronologi ditulis apa adanya; peserta yang disebut harus peserta event itu. R1.
 *
 * Input: id? (ubah tindakan/selesai), ujian_event_id, ujian_ruang_sesi_id?, ujian_event_peserta_id?, jenis, tingkat,
 * kronologi, tindakan?, selesai?.
 */
final class CatatInsiden extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat insiden ujian';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function prepare(array $input): array
    {
        if (! empty($input['id']) && ($i = UjianInsiden::query()->find((int) $input['id'])) !== null) {
            $input += ['ujian_event_id' => $i->ujian_event_id, 'ujian_ruang_sesi_id' => $i->ujian_ruang_sesi_id, 'jenis' => $i->jenis->value, 'tingkat' => $i->tingkat->value, 'kronologi' => $i->kronologi];
        }

        if (empty($input['ujian_event_id']) && ! empty($input['ujian_ruang_sesi_id'])) {
            $input['ujian_event_id'] = UjianRuangSesi::query()->whereKey((int) $input['ujian_ruang_sesi_id'])->value('ujian_event_id');
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $event = self::event($input['ujian_event_id'] ?? null);
        $boleh = $actor->isSystem() || $actor->can('ujian_event.kelola')
            || (! empty($input['ujian_ruang_sesi_id']) && AksesNaskah::bolehAwasi($actor, (int) $input['ujian_ruang_sesi_id']));

        return $event === null ? $actor->isSystem() || $actor->can('ujian_event.view') : $boleh && $this->bolehEvent($actor, $event);
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['nullable', 'integer', 'exists:ujian_insiden,id'],
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'ujian_ruang_sesi_id' => ['nullable', 'integer', Rule::exists('ujian_ruang_sesi', 'id')->where('ujian_event_id', (int) ($input['ujian_event_id'] ?? 0))],
            'ujian_event_peserta_id' => ['nullable', 'integer', Rule::exists('ujian_event_peserta', 'id')->where('ujian_event_id', (int) ($input['ujian_event_id'] ?? 0))],
            'jenis' => ['required', Rule::enum(JenisInsiden::class)],
            'tingkat' => ['required', Rule::enum(TingkatInsiden::class)],
            'kronologi' => ['required', 'string', 'min:5', 'max:1000'],
            'tindakan' => ['nullable', 'string', 'max:500'],
            'selesai' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $insiden = empty($input['id']) ? new UjianInsiden(['pada' => Carbon::now()]) : UjianInsiden::query()->lockForUpdate()->findOrFail($input['id']);

        if ($insiden->exists && $insiden->ujian_event_id !== (int) $input['ujian_event_id']) {
            throw ValidationException::withMessages(['id' => 'Insiden bukan milik event ini.']);
        }

        $sebelum = $insiden->exists ? $insiden->only(['tindakan', 'selesai']) : [];
        $insiden->fill(array_intersect_key($input, array_flip(['ujian_event_id', 'ujian_ruang_sesi_id', 'ujian_event_peserta_id', 'jenis', 'tingkat', 'kronologi', 'tindakan', 'selesai'])))->save();
        $peserta = $insiden->ujian_event_peserta_id ? UjianEventPeserta::query()->with('santri:id,nama')->find($insiden->ujian_event_peserta_id)?->santri?->nama : null;

        return ActionResult::ok(
            data: ['id' => $insiden->id],
            subject: $insiden,
            before: $sebelum,
            after: $insiden->only(['jenis', 'tingkat', 'tindakan', 'selesai', 'ujian_ruang_sesi_id']) + ['peserta' => $peserta],
            message: 'Insiden '.($sebelum === [] ? 'dicatat' : 'diperbarui').'.',
        );
    }
}
