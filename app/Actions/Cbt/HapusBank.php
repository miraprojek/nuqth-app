<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Validation\ValidationException;

/** Mengarsipkan (soft delete) bank yang tidak dipakai jadwal mana pun. R2. */
final class HapusBank extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus bank soal';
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
        return ['bank_soal_id' => ['required', 'integer', self::bankAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);

        if ($bank->jadwal()->exists()) {
            throw ValidationException::withMessages(['bank_soal_id' => 'Bank masih dipakai jadwal CBT. Hapus atau ganti banknya di jadwal dulu.']);
        }

        $bank->delete();

        return ActionResult::ok(data: ['id' => $bank->id], subject: $bank, before: ['nama' => $bank->nama], after: ['deleted_at' => now()->toDateTimeString()], message: "Bank soal {$bank->nama} diarsipkan.");
    }
}
