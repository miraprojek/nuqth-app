<?php

namespace App\Actions\Santri\Kesiswaan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Models\Ekskul;
use App\Models\EkskulAnggota;
use App\Models\Santri;
use App\Support\AksesUnit;
use App\Support\Pembinaan\PoinDisiplin;
use Illuminate\Validation\ValidationException;

/**
 * Menetapkan anggota aktif ekskul pada tahun ajaran aktif masing-masing unit santri. Anggota yang tidak
 * lagi ada di daftar diberi tanggal keluar (riwayat & nilai tetap). R1.
 *
 * Input: ekskul_id, santri_ids[] (≤ 300).
 */
final class AturAnggotaEkskul extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur anggota ekstrakurikuler';
    }

    public function permission(): string
    {
        return 'ekskul.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $ekskul = Ekskul::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'ekskul_id'));

        if ($ekskul !== null && $ekskul->unit_id !== null && ! AksesUnit::boleh($actor, $ekskul->unit_id)) {
            return false;
        }

        $ids = array_filter((array) ($input['santri_ids'] ?? []), 'is_numeric');

        return Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->pluck('unit_id')->unique()
            ->every(fn (mixed $u): bool => AksesUnit::boleh($actor, (int) $u));
    }

    public function rules(array $input): array
    {
        return [
            'ekskul_id' => ['required', 'integer', 'exists:ekskul,id,deleted_at,NULL'],
            'santri_ids' => ['present', 'array', 'max:300'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ekskul = Ekskul::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['ekskul_id']);
        $ids = array_map('intval', (array) $input['santri_ids']);

        if (count($ids) > $ekskul->kapasitas) {
            throw ValidationException::withMessages(['santri_ids' => "Kapasitas ekskul {$ekskul->kapasitas}; dipilih ".count($ids).'.']);
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->get(['id', 'nama', 'unit_id', 'status']);
        $ta = [];

        foreach ($santri as $s) {
            if ($s->status !== StatusSantri::Aktif || ($ekskul->unit_id !== null && $s->unit_id !== $ekskul->unit_id)) {
                throw ValidationException::withMessages(['santri_ids' => "{$s->nama} bukan ".mb_strtolower(istilah('santri')).' aktif unit ekskul ini.']);
            }

            $ta[$s->id] = $ta[$s->id] ?? PoinDisiplin::tahunAjaranAktif($s->unit_id)
                ?? throw ValidationException::withMessages(['santri_ids' => 'Unit '.$s->nama.' belum punya tahun ajaran aktif.']);
        }

        $aktif = $ekskul->anggotaAktif()->pluck('santri_id')->map(fn ($id): int => (int) $id)->all();
        $keluar = array_values(array_diff($aktif, $ids));
        $masuk = array_values(array_diff($ids, $aktif));

        EkskulAnggota::query()->where('ekskul_id', $ekskul->id)->whereIn('santri_id', $keluar)->whereNull('keluar_pada')
            ->update(['keluar_pada' => today(), 'updated_by' => $actor->userId]);

        foreach ($masuk as $id) {
            EkskulAnggota::query()->updateOrCreate(
                ['ekskul_id' => $ekskul->id, 'santri_id' => $id, 'tahun_ajaran_id' => $ta[$id]],
                ['keluar_pada' => null],
            );
        }

        return ActionResult::ok(
            data: ['ekskul_id' => $ekskul->id, 'masuk' => count($masuk), 'keluar' => count($keluar)],
            subject: $ekskul,
            before: ['santri_ids' => $aktif],
            after: ['santri_ids' => $ids],
            message: "Anggota ekskul {$ekskul->nama}: ".count($ids).'.',
        );
    }
}
