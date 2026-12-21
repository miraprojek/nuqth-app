<?php

namespace App\Actions\Cbt;

use App\Agent\Actor;
use App\Models\BankSoal;
use App\Support\Cbt\AksesBank;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/** Cakupan & penguncian bank soal untuk semua Action yang menulis soal CBT. */
trait KelolaBank
{
    protected static function bank(mixed $id): ?BankSoal
    {
        return is_numeric($id) ? BankSoal::query()->withoutGlobalScopes()->whereNull('deleted_at')->find((int) $id) : null;
    }

    /** @param  array<string, mixed>  $input */
    protected function bolehBank(Actor $actor, array $input): bool
    {
        return AksesBank::boleh($actor, self::bank($input['bank_soal_id'] ?? null));
    }

    protected static function bankAda(): Exists
    {
        return Rule::exists('bank_soal', 'id')->whereNull('deleted_at');
    }

    /** Baris bank dikunci selama transaksi, jadi peserta pertama yang mulai tidak pernah berpapasan dengan perubahan soal. */
    protected static function bankTerbuka(int $id): BankSoal
    {
        $bank = BankSoal::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($id);

        if ($bank->terkunci()) {
            throw ValidationException::withMessages(['bank_soal_id' => 'Bank ini sudah dikerjakan peserta, jadi soalnya terkunci. Duplikat bank untuk membuat versi baru.']);
        }

        return $bank;
    }

    /** Naikkan versi bank (cache paket soal) — selalu lebih besar dari versi sebelumnya. */
    protected static function sentuh(BankSoal $bank): void
    {
        $kini = now();
        $bank->updated_at = $kini->greaterThan($bank->updated_at) ? $kini : $bank->updated_at->copy()->addMicrosecond();
        $bank->save();
    }

    /** @return list<int> */
    protected static function gambarBank(BankSoal $bank): array
    {
        return array_values(array_map(intval(...), $bank->gambar()->pluck('id')->all()));
    }
}
