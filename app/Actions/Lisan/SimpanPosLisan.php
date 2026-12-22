<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Models\MapelKelas;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPos;
use App\Models\UjianLisanTemplate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pos ujian lisan (Tahap 12C-2, D-157): satu mata uji × jenis kelamin, kode `A-01` (huruf per mapel, nomor urut),
 * ruang, 1–3 penguji, menit per giliran, 1–3 peserta per giliran, dan salinan template. Mapel/L-P tidak bisa diubah
 * dan pos tidak bisa dihapus setelah rotasi disusun. R1.
 *
 * Input: ujian_event_id, id?, hapus?, mapel_id, jk (L|P), kode?, ruang_id?, maks_penguji, menit, per_giliran, ujian_lisan_template_id.
 */
final class SimpanPosLisan extends AksiLisan
{
    public function title(): string
    {
        return 'Simpan pos ujian lisan';
    }

    public function rules(array $input): array
    {
        if (! empty($input['hapus'])) {
            return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'id' => ['required', 'integer'], 'hapus' => ['boolean']];
        }

        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'id' => ['nullable', 'integer'],
            'mapel_id' => ['required', 'integer', 'exists:mapel,id'],
            'jk' => ['required', Rule::in(['L', 'P'])],
            'kode' => ['nullable', 'string', 'max:12', 'regex:/^[A-Z]{1,3}-\d{2}$/'],
            'ruang_id' => ['nullable', 'integer', 'exists:ruang,id'],
            'maks_penguji' => ['required', 'integer', 'min:1', 'max:3'],
            'menit' => ['required', 'integer', 'min:2', 'max:60'],
            'per_giliran' => ['required', 'integer', 'min:1', 'max:3'],
            'ujian_lisan_template_id' => ['required', 'integer', Rule::exists('ujian_lisan_template', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::eventSusun($input['ujian_event_id']);
        $pos = isset($input['id']) ? UjianLisanPos::query()->where('ujian_event_id', $event->id)->find($input['id'])
            ?? throw ValidationException::withMessages(['id' => 'Pos tidak ditemukan di event ini.']) : new UjianLisanPos(['ujian_event_id' => $event->id]);
        $berotasi = $pos->exists && UjianLisanMajelis::query()->where('ujian_lisan_pos_id', $pos->id)->exists();

        if (! empty($input['hapus'])) {
            if ($berotasi) {
                throw ValidationException::withMessages(['id' => 'Pos sudah masuk rotasi; susun ulang rotasi tanpa pos ini lebih dulu.']);
            }

            $before = $pos->only(['kode', 'mapel_id', 'jk']);
            $pos->delete();

            return ActionResult::ok(data: ['id' => $input['id']], subject: $event, before: $before, after: [], message: "Pos {$before['kode']} dihapus.");
        }

        if (! MapelKelas::query()->withoutGlobalScopes()->whereIn('kelas_id', $event->kelas()->pluck('kelas.id'))->where('mapel_id', $input['mapel_id'])->exists()) {
            throw ValidationException::withMessages(['mapel_id' => 'Mapel ini tidak diajarkan di rombel peserta event.']);
        }

        if ($berotasi && ((int) $input['mapel_id'] !== $pos->mapel_id || $input['jk'] !== $pos->jk->value)) {
            throw ValidationException::withMessages(['mapel_id' => 'Mapel dan putra/putri pos tidak bisa diubah setelah rotasi disusun.']);
        }

        $template = UjianLisanTemplate::query()->findOrFail($input['ujian_lisan_template_id']);

        if ($template->unit_id !== null && $template->unit_id !== $event->unit_id) {
            throw ValidationException::withMessages(['ujian_lisan_template_id' => 'Template milik unit lain.']);
        }

        $kode = $input['kode'] ?? ($pos->exists && (int) $input['mapel_id'] === $pos->mapel_id ? $pos->kode : self::kodeBaru($event->id, (int) $input['mapel_id']));

        if (UjianLisanPos::query()->where('ujian_event_id', $event->id)->where('kode', $kode)->whereKeyNot($pos->id)->exists()) {
            throw ValidationException::withMessages(['kode' => "Kode {$kode} sudah dipakai."]);
        }

        if (UjianLisanPos::query()->where('ujian_event_id', $event->id)->where('mapel_id', $input['mapel_id'])->where('jk', $input['jk'])->whereKeyNot($pos->id)->exists()) {
            throw ValidationException::withMessages(['mapel_id' => 'Mapel ini sudah punya pos untuk kelompok yang sama.']);
        }

        $before = $pos->exists ? $pos->only(['kode', 'mapel_id', 'jk', 'ruang_id', 'maks_penguji', 'menit', 'per_giliran']) : [];
        $pos->fill([
            'mapel_id' => (int) $input['mapel_id'], 'jk' => $input['jk'], 'kode' => $kode, 'ruang_id' => $input['ruang_id'] ?? null,
            'maks_penguji' => (int) $input['maks_penguji'], 'menit' => (int) $input['menit'], 'per_giliran' => (int) $input['per_giliran'],
            'ujian_lisan_template_id' => $template->id,
            'template_json' => $template->only(['nama', 'bahasa', 'skala_min', 'skala_maks', 'aspek', 'predikat']),
            'urutan' => $pos->urutan ?: (int) UjianLisanPos::query()->where('ujian_event_id', $event->id)->max('urutan') + 1,
        ])->save();

        return ActionResult::ok(data: ['id' => $pos->id, 'kode' => $kode], subject: $pos, before: $before,
            after: $pos->only(['kode', 'mapel_id', 'jk', 'ruang_id', 'maks_penguji', 'menit', 'per_giliran']), message: "Pos {$kode} tersimpan.");
    }

    /** Huruf per mapel (urutan pos pertama mapel itu), nomor urut dalam huruf: A-01, A-02, B-01, … */
    private static function kodeBaru(int $eventId, int $mapelId): string
    {
        $semua = UjianLisanPos::query()->where('ujian_event_id', $eventId)->orderBy('urutan')->orderBy('id')->get(['mapel_id', 'kode']);
        $huruf = $semua->firstWhere('mapel_id', $mapelId)?->kode;
        $huruf = $huruf !== null ? explode('-', $huruf)[0] : chr(65 + $semua->map(fn (UjianLisanPos $p): string => explode('-', $p->kode)[0])->unique()->count());
        $nomor = $semua->filter(fn (UjianLisanPos $p): bool => str_starts_with($p->kode, $huruf.'-'))->count() + 1;

        return sprintf('%s-%02d', $huruf, $nomor);
    }
}
