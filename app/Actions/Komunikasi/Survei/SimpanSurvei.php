<?php

namespace App\Actions\Komunikasi\Survei;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KategoriSurveiMutu;
use App\Enums\StatusLayanan;
use App\Models\Survei;
use App\Models\SurveiPertanyaan;
use Illuminate\Validation\Rule;

/**
 * Pembuat survei: judul, target peran, anonim, rentang tanggal, dan daftar pertanyaan (pilihan tunggal, ganda,
 * skala 1–5, teks). Survei bertanda `kategori_mutu` menjadi sumber indikator Rapor Pondok (§8.2). Hanya draf yang dapat diubah. R1.
 */
final class SimpanSurvei extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan survei';
    }

    public function permission(): string
    {
        return 'survei.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'survei_id' => ['nullable', 'integer', 'exists:survei,id'],
            'judul' => ['required', 'string', 'max:191'],
            'deskripsi' => ['nullable', 'string', 'max:3000'],
            'target_peran' => ['required', 'array', 'min:1'],
            'target_peran.*' => ['string', Rule::in(array_keys((array) config('nuqth_izin.peran')))],
            'anonim' => ['required', 'boolean'],
            'kategori_mutu' => ['nullable', Rule::enum(KategoriSurveiMutu::class)],
            'mulai' => ['nullable', 'date_format:Y-m-d'],
            'selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'pertanyaan' => ['required', 'array', 'min:1', 'max:50'],
            'pertanyaan.*.teks' => ['required', 'string', 'max:500'],
            'pertanyaan.*.jenis' => ['required', Rule::in(['pilihan', 'ganda', 'skala', 'teks'])],
            'pertanyaan.*.opsi' => ['nullable', 'array', 'max:20'],
            'pertanyaan.*.opsi.*' => ['string', 'max:150'],
            'pertanyaan.*.wajib' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        foreach ($input['pertanyaan'] as $i => $p) {
            if (in_array($p['jenis'], ['pilihan', 'ganda'], true) && count(array_filter($p['opsi'] ?? [])) < 2) {
                return ActionResult::rejected('Pertanyaan nomor '.($i + 1).' membutuhkan minimal dua opsi.');
            }
        }

        $data = ['judul' => $input['judul'], 'deskripsi' => $input['deskripsi'] ?? null, 'target' => ['peran' => array_values($input['target_peran'])],
            'anonim' => (bool) $input['anonim'], 'kategori_mutu' => $input['kategori_mutu'] ?? null, 'mulai' => $input['mulai'] ?? null, 'selesai' => $input['selesai'] ?? null, 'unit_id' => $input['unit_id'] ?? null];

        if (isset($input['survei_id'])) {
            $s = Survei::query()->lockForUpdate()->findOrFail((int) $input['survei_id']);

            if ($s->status !== StatusLayanan::Draf) {
                return ActionResult::rejected('Survei yang sudah dibuka tidak dapat diubah.');
            }

            $s->fill($data)->save();
            $s->pertanyaan()->delete();
        } else {
            $s = Survei::query()->create([...$data, 'status' => StatusLayanan::Draf]);
        }

        foreach (array_values($input['pertanyaan']) as $i => $p) {
            SurveiPertanyaan::query()->create(['survei_id' => $s->id, 'urutan' => $i + 1, 'teks' => $p['teks'], 'jenis' => $p['jenis'],
                'opsi' => in_array($p['jenis'], ['pilihan', 'ganda'], true) ? array_values(array_filter($p['opsi'] ?? [])) : null, 'wajib' => (bool) ($p['wajib'] ?? true)]);
        }

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['judul' => $s->judul, 'pertanyaan' => count($input['pertanyaan'])],
            message: 'Survei disimpan.');
    }
}
