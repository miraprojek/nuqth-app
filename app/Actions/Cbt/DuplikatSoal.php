<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Soal;
use Illuminate\Validation\Rule;

/** Menyalin satu soal di bank yang sama, tepat di bawah aslinya. R1. */
final class DuplikatSoal extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Duplikat soal CBT';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehBank($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'bank_soal_id' => ['required', 'integer', self::bankAda()],
            'soal_id' => ['required', 'integer', Rule::exists('soal', 'id')->where('bank_soal_id', self::id($input, 'bank_soal_id') ?? 0)->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);
        $asal = Soal::query()->withoutGlobalScopes()->findOrFail($input['soal_id']);
        $bank->soal()->where('nomor', '>', $asal->nomor)->increment('nomor');
        $salinan = SimpanSoalBank::soalBaru($bank)->fill([...$asal->only(Soal::KOLOM_CBT), 'nomor' => $asal->nomor + 1]);
        $salinan->save();
        self::sentuh($bank);

        return ActionResult::ok(data: ['id' => $salinan->id, 'nomor' => $salinan->nomor], subject: $salinan, before: [], after: ['disalin_dari' => $asal->id, 'nomor' => $salinan->nomor], message: "Soal disalin sebagai nomor {$salinan->nomor}.");
    }
}
