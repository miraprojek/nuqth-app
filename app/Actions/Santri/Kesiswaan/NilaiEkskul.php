<?php

namespace App\Actions\Santri\Kesiswaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Ekskul;
use App\Models\EkskulAnggota;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Memberi nilai ekskul (A–D + deskripsi) per semester untuk anggota aktif; dipakai rapor. R1.
 *
 * Input: ekskul_id, semester (ganjil|genap), entri[{santri_id, nilai, deskripsi?}].
 */
final class NilaiEkskul extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Nilai ekstrakurikuler';
    }

    public function permission(): string
    {
        return 'ekskul.presensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && CatatPresensiEkskul::bolehEkskul($actor, self::id($input, 'ekskul_id'));
    }

    public function rules(array $input): array
    {
        return [
            'ekskul_id' => ['required', 'integer', 'exists:ekskul,id,deleted_at,NULL'],
            'semester' => ['required', Rule::in(['ganjil', 'genap'])],
            'entri' => ['required', 'array', 'min:1', 'max:300'],
            'entri.*.santri_id' => ['required', 'integer', 'distinct'],
            'entri.*.nilai' => ['required', Rule::in(array_keys(EkskulAnggota::NILAI))],
            'entri.*.deskripsi' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ekskul = Ekskul::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['ekskul_id']);
        $anggota = $ekskul->anggotaAktif()->get()->keyBy('santri_id');
        $kolom = $input['semester'] === 'ganjil' ? 'nilai_ganjil' : 'nilai_genap';

        foreach ((array) $input['entri'] as $e) {
            /** @var EkskulAnggota|null $a */
            $a = $anggota->get((int) $e['santri_id']);

            if ($a === null) {
                throw ValidationException::withMessages(['entri' => 'Ada '.mb_strtolower(istilah('santri')).' yang bukan anggota aktif ekskul ini.']);
            }

            $a->fill([$kolom => $e['nilai'], ...(($e['deskripsi'] ?? null) ? ['deskripsi' => $e['deskripsi']] : [])])->save();
        }

        $jumlah = count((array) $input['entri']);

        return ActionResult::ok(
            data: ['jumlah' => $jumlah],
            subject: $ekskul,
            before: [],
            after: ['semester' => $input['semester'], 'jumlah' => $jumlah],
            message: "Nilai {$ekskul->nama} semester {$input['semester']} tersimpan ({$jumlah}).",
        );
    }
}
