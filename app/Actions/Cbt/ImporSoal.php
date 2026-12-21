<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\Cbt\BerkasSoal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Impor soal dari baris Excel: semua baris diperiksa dulu, satu saja salah berarti tidak ada yang disimpan.
 * Mode `ganti` mengarsipkan soal lama. Ditolak bila bank sudah dikerjakan peserta. R2.
 */
final class ImporSoal extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Impor soal CBT';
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
            'mode' => ['required', Rule::in(['tambah', 'ganti'])],
            'baris_soal' => ['required', 'array', 'min:1', 'max:'.BerkasSoal::MAKS_BARIS],
            'baris_soal.*' => ['array'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bank = self::bankTerbuka((int) $input['bank_soal_id']);
        [$kolom, $galat] = [[], []];

        foreach (array_values($input['baris_soal']) as $i => $baris) {
            try {
                $butir = Validator::make(BerkasSoal::keButir($baris), SimpanSoalBank::aturanButir())->validate();
                $kolom[] = SimpanSoalBank::kolom($butir);
            } catch (ValidationException $e) {
                $galat[] = 'Baris '.(int) ($baris['_baris'] ?? $i + 2).': '.Arr::first(Arr::flatten($e->errors()));
            }
        }

        if ($galat !== []) {
            $lebih = count($galat) - 10;
            throw ValidationException::withMessages(['baris_soal' => [...array_slice($galat, 0, 10), ...($lebih > 0 ? ["… dan {$lebih} baris lain."] : []), 'Tidak ada soal yang disimpan.']]);
        }

        $lama = $bank->soal()->count();

        if ($input['mode'] === 'ganti') {
            $bank->soal()->delete();
        }

        $nomor = $input['mode'] === 'ganti' ? 0 : $lama;

        foreach ($kolom as $k) {
            SimpanSoalBank::soalBaru($bank)->fill([...$k, 'nomor' => ++$nomor])->save();
        }

        self::sentuh($bank);

        return ActionResult::ok(
            data: ['diimpor' => count($kolom), 'total' => $nomor],
            subject: $bank,
            before: ['jumlah_soal' => $lama],
            after: ['jumlah_soal' => $nomor, 'mode' => $input['mode']],
            message: count($kolom).' soal diimpor. Bank kini berisi '.$nomor.' soal.',
        );
    }
}
