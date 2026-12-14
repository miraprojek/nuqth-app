<?php

namespace App\Actions\Asrama;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KategoriKasus;
use App\Enums\StatusKasus;
use App\Models\AsramaGedung;
use App\Models\KasusBk;
use App\Models\KejadianAsrama;
use App\Models\Santri;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menindaklanjuti kejadian asrama: catat tindakan, tutup, dan/atau teruskan ke BK (membuka kasus BK
 * untuk santri pertama yang terlibat). R1.
 *
 * Input: id, tindakan, status (terbuka|selesai), teruskan_bk?.
 */
final class TindakLanjutKejadianAsrama extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tindak lanjut kejadian asrama';
    }

    public function permission(): string
    {
        return 'asrama.kejadian';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $k = KejadianAsrama::query()->find(self::id($input, 'id'));
        $unit = $k === null ? null : AsramaGedung::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($k->asrama_gedung_id)->value('unit_id');

        return $unit === null || AksesUnit::boleh($actor, (int) $unit);
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:kejadian_asrama,id,deleted_at,NULL'],
            'tindakan' => ['required', 'string', 'min:3', 'max:1000'],
            'status' => ['required', Rule::in(['terbuka', 'selesai'])],
            'teruskan_bk' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kejadian = KejadianAsrama::query()->findOrFail((int) $input['id']);
        $data = ['tindakan' => trim((string) $input['tindakan']), 'status' => $input['status']];

        if (($input['teruskan_bk'] ?? false) && $kejadian->kasus_bk_id === null) {
            $santriId = $kejadian->santri_ids[0] ?? null;
            $santri = $santriId === null ? null : Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->find($santriId);

            if ($santri === null) {
                throw ValidationException::withMessages(['teruskan_bk' => 'Kejadian tanpa '.mb_strtolower(istilah('santri')).' terlibat tidak bisa diteruskan ke BK.']);
            }

            $kasus = KasusBk::query()->create([
                'unit_id' => $santri->unit_id,
                'santri_id' => $santri->id,
                'judul' => 'Kejadian asrama: '.$kejadian->judul,
                'kategori' => KategoriKasus::Disiplin,
                'status' => StatusKasus::Terbuka,
                'tanggal_buka' => today(),
                'ringkasan' => $kejadian->uraian,
                'sumber' => 'kejadian_asrama',
                'sumber_id' => $kejadian->id,
            ]);
            $data['kasus_bk_id'] = $kasus->id;
        }

        [$before, $after] = $this->ubahModel($kejadian, $data);

        return ActionResult::ok(
            data: ['id' => $kejadian->id, 'kasus_bk_id' => $kejadian->kasus_bk_id],
            subject: $kejadian,
            before: $before,
            after: $after,
            message: isset($data['kasus_bk_id']) ? 'Kejadian diteruskan ke BK.' : 'Tindak lanjut kejadian tersimpan.',
        );
    }
}
