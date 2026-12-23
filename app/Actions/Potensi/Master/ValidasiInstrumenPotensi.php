<?php

namespace App\Actions\Potensi\Master;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiInstrumen;
use App\Queries\Potensi\RekapPotensi;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * UJI_COBA → BAKU (§B6.4): versi baru dibuat dari butir yang masih aktif, versi lama dinonaktifkan dan hasilnya tetap menunjuk versi itu.
 * Data yang belum memenuhi ambang boleh dibakukan asal beralasan; angkanya ikut tercatat di audit (D-197).
 */
final class ValidasiInstrumenPotensi extends Action
{
    use CakupanUnit;

    public const N_MINIMAL = 100;

    public const ALPHA_MINIMAL = 0.7;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Bakukan instrumen potensi';
    }

    public function permission(): string
    {
        return 'potensi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PotensiInstrumen::class, self::id($input, 'instrumen_id'));
    }

    public function rules(array $input): array
    {
        return [
            'instrumen_id' => ['required', 'integer', Rule::exists('potensi_instrumen', 'id')->whereNull('deleted_at')],
            'alasan' => ['nullable', 'string', 'min:10', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lama = PotensiInstrumen::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['instrumen_id']);
        $saudara = fn () => PotensiInstrumen::query()->withoutGlobalScope('unit')->where('unit_id', $lama->unit_id);

        if ($lama->status_validasi !== 'UJI_COBA' || $saudara()->where('kode', $lama->kode)->where('versi', '>', $lama->versi)->exists()) {
            throw ValidationException::withMessages(['instrumen_id' => 'Hanya versi terbaru yang berstatus uji coba yang bisa dibakukan.']);
        }

        $mutu = RekapPotensi::kualitasInstrumen($lama);
        $alpha = array_column($mutu['dimensi'], 'kr20', 'kode');
        $kurang = [
            ...($mutu['n'] < self::N_MINIMAL ? ["responden {$mutu['n']} dari ".self::N_MINIMAL] : []),
            ...array_map(fn (string $k): string => "reliabilitas {$k} di bawah 0,70", array_keys(array_filter($alpha, fn (?float $a): bool => $a === null || $a < self::ALPHA_MINIMAL))),
        ];

        if ($kurang !== [] && blank($input['alasan'] ?? null)) {
            throw ValidationException::withMessages(['alasan' => 'Data uji coba belum memenuhi ambang ('.implode(', ', $kurang).'). Tuliskan alasannya bila tetap dibakukan.']);
        }

        $baru = $lama->replicate(['created_by', 'updated_by'])->fill(['versi' => $lama->versi + 1, 'status_validasi' => 'BAKU']);
        $baru->save();
        $salin = function (Collection $daftar) use ($baru): void {
            foreach ($daftar as $m) {
                $m->replicate(['created_by', 'updated_by'])->fill(['instrumen_id' => $baru->id])->save();
            }
        };
        $salin($lama->dimensi()->get()->toBase());
        $salin($lama->butir()->where('aktif', true)->get()->toBase());
        $salin($lama->kategori()->get()->toBase());
        $lama->update(['aktif' => false]);
        // Angket pengamat (EQ_WALI) memakai dimensi instrumen induknya, jadi ikut menunjuk versi baru.
        $saudara()->where('dimensi_ref_id', $lama->id)->get()->each(fn (PotensiInstrumen $i) => $i->update(['dimensi_ref_id' => $baru->id]));

        return ActionResult::ok(
            data: ['instrumen_id' => $baru->id, 'versi' => $baru->versi], subject: $baru, before: ['status_validasi' => 'UJI_COBA', 'versi' => $lama->versi],
            after: ['status_validasi' => 'BAKU', 'versi' => $baru->versi, 'responden' => $mutu['n'], 'reliabilitas' => $alpha, 'alasan' => $input['alasan'] ?? null],
            message: "{$baru->nama} dibakukan sebagai versi {$baru->versi}.",
        );
    }
}
