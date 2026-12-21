<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKelamin;
use App\Models\Ruang;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangEvent;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tetapkan ruang event: denah baris × kolom dan kekhususan L/P (D-144). R1. Daftar menggantikan susunan sebelumnya;
 * peserta di ruang yang dilepas atau kursinya di luar denah baru dikosongkan penempatannya.
 *
 * Input: ujian_event_id, ruang[{ruang_id, baris, kolom, jk_khusus?}].
 */
final class AturRuangEvent extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur ruang event ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'ruang' => ['present', 'array', 'max:100'],
            'ruang.*.ruang_id' => ['required', 'integer', 'distinct', Rule::exists('ruang', 'id')->whereNull('deleted_at')],
            'ruang.*.baris' => ['required', 'integer', 'between:1,30'],
            'ruang.*.kolom' => ['required', 'integer', 'between:1,20'],
            'ruang.*.jk_khusus' => ['nullable', Rule::enum(JenisKelamin::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event);

        $ids = array_map(intval(...), array_column($input['ruang'], 'ruang_id'));
        $luar = Ruang::query()->withoutGlobalScopes()->whereIn('id', $ids)->get()->first(fn (Ruang $r): bool => $r->unit_id !== null && ! AksesUnit::boleh($actor, $r->unit_id));
        if ($luar !== null) {
            throw ValidationException::withMessages(['ruang' => "Ruang {$luar->nama} di luar cakupan unit Anda."]);
        }

        $potret = fn (): array => $event->ruang()->get()->map(fn (UjianRuangEvent $r): array => [...$r->only(['ruang_id', 'baris', 'kolom']), 'jk_khusus' => $r->jk_khusus?->value])->all();
        $before = $potret();
        $kosong = ['ruang_id' => null, 'kursi' => null];
        $peserta = fn () => UjianEventPeserta::query()->where('ujian_event_id', $event->id)->whereNotNull('ruang_id');

        UjianRuangEvent::query()->where('ujian_event_id', $event->id)->whereNotIn('ruang_id', $ids)->delete();
        $dilepas = $peserta()->whereNotIn('ruang_id', $ids)->update($kosong);

        foreach (array_values($input['ruang']) as $i => $r) {
            $jk = ($r['jk_khusus'] ?? null) ?: null;
            $lama = UjianRuangEvent::query()->where('ujian_event_id', $event->id)->where('ruang_id', (int) $r['ruang_id'])->first();
            UjianRuangEvent::query()->updateOrCreate(
                ['ujian_event_id' => $event->id, 'ruang_id' => (int) $r['ruang_id']],
                // Label hasil Smart Seating tetap "otomatis" selama tidak diubah; label lain dianggap pilihan manual.
                ['baris' => (int) $r['baris'], 'kolom' => (int) $r['kolom'], 'jk_khusus' => $jk, 'urutan' => $i + 1,
                    'jk_otomatis' => $jk !== null && $lama?->jk_otomatis && $lama->jk_khusus?->value === $jk],
            );
            $dilepas += $peserta()->where('ruang_id', (int) $r['ruang_id'])
                ->where(function ($q) use ($r, $jk): void {
                    $q->where('kursi', '>', (int) $r['baris'] * (int) $r['kolom']);
                    if ($jk !== null) {
                        $q->orWhereHas('santri', fn ($s) => $s->where('jk', '!=', $jk));
                    }
                })->update($kosong);
        }

        return ActionResult::ok(
            data: ['ruang' => count($ids), 'dilepas' => $dilepas],
            subject: $event,
            before: ['ruang' => $before],
            after: ['ruang' => $potret()],
            warnings: $dilepas > 0 ? ["{$dilepas} peserta perlu ditempatkan ulang karena ruang/denahnya berubah."] : [],
            message: count($ids).' ruang ditetapkan.',
        );
    }
}
