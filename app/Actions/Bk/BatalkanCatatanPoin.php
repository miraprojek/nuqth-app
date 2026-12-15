<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pelanggaran;
use App\Models\PrestasiSantri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membatalkan catatan pelanggaran/prestasi yang keliru (tidak dihapus; status `batal` + alasan). R2.
 * Tindakan & surat panggilan yang sudah terbit tidak otomatis dicabut — batalkan suratnya terpisah.
 *
 * Input: jenis (pelanggaran|prestasi), id, alasan.
 */
final class BatalkanCatatanPoin extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Batalkan catatan poin';
    }

    public function permission(): string
    {
        return 'bk.batal';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $model = ($input['jenis'] ?? null) === 'prestasi' ? PrestasiSantri::class : Pelanggaran::class;

        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, $model, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        $tabel = ($input['jenis'] ?? null) === 'prestasi' ? 'prestasi_santri' : 'pelanggaran';

        return [
            'jenis' => ['required', Rule::in(['pelanggaran', 'prestasi'])],
            'id' => ['required', 'integer', "exists:{$tabel},id,deleted_at,NULL"],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $model = $input['jenis'] === 'prestasi'
            ? PrestasiSantri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id'])
            : Pelanggaran::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        if ($model->getAttribute('status') === 'batal') {
            throw ValidationException::withMessages(['id' => 'Catatan ini sudah dibatalkan.']);
        }

        [$before, $after] = $this->ubahModel($model, ['status' => 'batal', 'alasan_batal' => trim((string) $input['alasan'])]);

        return ActionResult::ok(
            data: ['id' => $model->getKey()],
            subject: $model,
            before: $before,
            after: $after,
            warnings: ['Tindakan atau surat panggilan yang sudah terbit tidak ikut dibatalkan.'],
            message: 'Catatan poin dibatalkan.',
        );
    }
}
