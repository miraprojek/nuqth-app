<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Soal;
use Illuminate\Validation\ValidationException;

/** Menyusun ulang nomor soal bank menurut daftar id lengkap. R1. */
final class UrutkanSoal extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Urutkan soal CBT';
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
            'soal_ids' => ['required', 'array', 'max:500'],
            'soal_ids.*' => ['integer', 'distinct'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);
        $lama = array_map(intval(...), $bank->soal()->pluck('id')->all());
        $baru = array_map(intval(...), $input['soal_ids']);

        if (array_diff($lama, $baru) !== [] || count($lama) !== count($baru)) {
            throw ValidationException::withMessages(['soal_ids' => 'Daftar soal berubah sejak halaman dibuka. Muat ulang lalu coba lagi.']);
        }

        foreach ($baru as $i => $id) {
            Soal::query()->withoutGlobalScopes()->whereKey($id)->update(['nomor' => $i + 1]);
        }

        self::sentuh($bank);

        return ActionResult::ok(data: ['jumlah' => count($baru)], subject: $bank, before: ['soal_ids' => $lama], after: ['soal_ids' => $baru], message: 'Urutan soal diperbarui.');
    }
}
