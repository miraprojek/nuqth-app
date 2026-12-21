<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Soal;
use Illuminate\Validation\Rule;

/** Mengarsipkan soal dari bank yang belum dikerjakan peserta, lalu merapikan nomor. R2. */
final class HapusSoalBank extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus soal CBT';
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
        $soal = Soal::query()->withoutGlobalScopes()->findOrFail($input['soal_id']);
        $soal->delete();
        $bank->soal()->where('nomor', '>', $soal->nomor)->decrement('nomor');
        self::sentuh($bank);

        return ActionResult::ok(data: ['id' => $soal->id], subject: $soal, before: ['nomor' => $soal->nomor, 'jenis' => $soal->jenis->value], after: ['deleted_at' => now()->toDateTimeString()], message: "Soal nomor {$soal->nomor} dihapus.");
    }
}
