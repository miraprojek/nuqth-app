<?php

namespace App\Actions\Santri\Kesiswaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Kebiasaan;
use App\Enums\SumberKebiasaan;
use App\Models\KebiasaanHarian;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Jurnal 7 Kebiasaan Anak Indonesia Hebat (SPEC §6.7 Kesiswaan) untuk banyak santri per hari: bangun pagi,
 * beribadah, berolahraga, makan sehat & bergizi, gemar belajar, bermasyarakat, tidur cepat. Satu baris per
 * santri per tanggal; mengisi ulang = memperbarui. Maksimal 7 hari ke belakang. R1.
 *
 * Input: tanggal, sumber, entri[{santri_id, bangun_pagi..tidur_cepat (bool), catatan?}] (≤ 100).
 */
final class IsiKebiasaanHarian extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi jurnal 7 kebiasaan';
    }

    public function permission(): string
    {
        return 'kesiswaan.kebiasaan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        foreach ((array) ($input['entri'] ?? []) as $e) {
            if (is_array($e) && is_numeric($e['santri_id'] ?? null) && ! AksesPembinaan::santri($actor, (int) $e['santri_id'])) {
                return false;
            }
        }

        return true;
    }

    public function rules(array $input): array
    {
        $rules = [
            'tanggal' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(7)->toDateString()],
            'sumber' => ['required', Rule::enum(SumberKebiasaan::class)],
            'entri' => ['required', 'array', 'min:1', 'max:100'],
            'entri.*.santri_id' => ['required', 'integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
            'entri.*.catatan' => ['nullable', 'string', 'max:255'],
        ];

        foreach (Kebiasaan::kolom() as $kolom) {
            $rules["entri.*.{$kolom}"] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey(array_column((array) $input['entri'], 'santri_id'))->pluck('unit_id', 'id');
        $total = 0;

        foreach ((array) $input['entri'] as $e) {
            $nilai = [];

            foreach (Kebiasaan::kolom() as $kolom) {
                $nilai[$kolom] = (bool) ($e[$kolom] ?? false);
            }

            $skor = count(array_filter($nilai));
            $total += $skor;

            KebiasaanHarian::query()->updateOrCreate(
                ['santri_id' => (int) $e['santri_id'], 'tanggal' => $tanggal],
                [...$nilai, 'unit_id' => (int) $santri[(int) $e['santri_id']], 'skor' => $skor, 'sumber' => $input['sumber'], 'catatan' => ($e['catatan'] ?? null) ?: null],
            );
        }

        $jumlah = count((array) $input['entri']);
        $rata = $jumlah === 0 ? 0 : round($total / $jumlah, 1);

        return ActionResult::ok(
            data: ['jumlah' => $jumlah, 'rata_skor' => $rata],
            before: [],
            after: ['tanggal' => $tanggal, 'sumber' => $input['sumber'], 'jumlah' => $jumlah, 'rata_skor' => $rata],
            message: "Jurnal 7 kebiasaan {$jumlah} ".mb_strtolower(istilah('santri'))." tersimpan (rata-rata {$rata}/7).",
        );
    }
}
