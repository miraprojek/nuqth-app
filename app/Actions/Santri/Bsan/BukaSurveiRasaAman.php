<?php

namespace App\Actions\Santri\Bsan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SurveiAman;
use Illuminate\Support\Str;

/**
 * Membuka survei rasa aman (Program Pondok Aman & Nyaman). Menghasilkan kode masuk 8 karakter yang
 * dibagikan di kelas/kamar; santri mengisi tanpa login dan tanpa identitas (D-070). R1.
 *
 * Input: unit_id?, judul, mulai, selesai.
 */
final class BukaSurveiRasaAman extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buka survei rasa aman';
    }

    public function permission(): string
    {
        return 'bsan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, ['unit_id' => $input['unit_id'] ?? null]);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'judul' => ['required', 'string', 'max:150'],
            'mulai' => ['required', 'date'],
            'selesai' => ['required', 'date', 'after_or_equal:mulai'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        do {
            $kode = Str::upper(Str::random(8));
        } while (preg_match('/[0O1IL]/', $kode) === 1 || SurveiAman::query()->withoutGlobalScopes(['unit', 'kelas'])->withTrashed()->where('kode', $kode)->exists());

        $survei = SurveiAman::query()->create([
            'unit_id' => $input['unit_id'] ?? null,
            'judul' => trim((string) $input['judul']),
            'kode' => $kode,
            'mulai' => $input['mulai'],
            'selesai' => $input['selesai'],
            'status' => 'dibuka',
        ]);

        return ActionResult::ok(
            data: ['id' => $survei->id, 'kode' => $kode],
            subject: $survei,
            before: [],
            after: $this->nilaiModel($survei, ['unit_id', 'judul', 'kode', 'mulai', 'selesai', 'status']),
            message: "Survei dibuka. Kode masuk: {$kode}.",
        );
    }
}
