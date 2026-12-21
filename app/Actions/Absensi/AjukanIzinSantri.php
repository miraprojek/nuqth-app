<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisIzinSantri;
use App\Enums\StatusIzinSantri;
use App\Enums\StatusSantri;
use App\Models\IzinSantri;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use App\Support\AksesUnit;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mengajukan surat izin keluar/pulang/sakit untuk santri (SPEC §6.4 Izin Keluar/Masuk). R1.
 * Izin baru tidak boleh beririsan dengan izin lain yang masih berjalan.
 *
 * Input: santri_id, jenis, keperluan, tujuan?, penjemput?, mulai, rencana_kembali (Y-m-d H:i).
 */
final class AjukanIzinSantri extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan izin '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'izin_santri.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $santri = Santri::query()->withoutGlobalScopes()->find(self::id($input, 'santri_id'));

        if ($santri === null) {
            return true;
        }

        $kelasIds = AksesKelas::ids($actor);

        return AksesUnit::boleh($actor, $santri->unit_id) && ($kelasIds === null || array_intersect(AnggotaRombel::kelasIds($santri), $kelasIds) !== []);
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'jenis' => ['required', Rule::enum(JenisIzinSantri::class)],
            'keperluan' => ['required', 'string', 'min:3', 'max:255'],
            'tujuan' => ['nullable', 'string', 'max:255'],
            'penjemput' => ['nullable', 'string', 'max:150'],
            'mulai' => ['required', 'date'],
            'rencana_kembali' => ['required', 'date', 'after:mulai'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail((int) $input['santri_id']);

        if ($santri->status !== StatusSantri::Aktif) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' tidak aktif.']);
        }

        $mulai = Carbon::parse((string) $input['mulai']);
        $kembali = Carbon::parse((string) $input['rencana_kembali']);

        $bentrok = IzinSantri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('santri_id', $santri->id)
            ->whereIn('status', StatusIzinSantri::nilaiBerjalan())
            ->where('mulai', '<', $kembali)
            ->where('rencana_kembali', '>', $mulai)
            ->first();

        if ($bentrok !== null) {
            throw ValidationException::withMessages(['mulai' => "{$santri->nama} masih punya izin berjalan ({$bentrok->status->getLabel()}) pada rentang waktu itu."]);
        }

        $izin = IzinSantri::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'jenis' => $input['jenis'],
            'keperluan' => trim((string) $input['keperluan']),
            'tujuan' => ($input['tujuan'] ?? null) ?: null,
            'penjemput' => ($input['penjemput'] ?? null) ?: null,
            'mulai' => $mulai,
            'rencana_kembali' => $kembali,
            'status' => StatusIzinSantri::Diajukan,
            'diajukan_oleh' => $actor->userId,
        ]);

        return ActionResult::ok(
            data: ['id' => $izin->id],
            subject: $izin,
            before: [],
            after: [...$this->nilaiModel($izin, ['santri_id', 'jenis', 'keperluan', 'tujuan', 'penjemput']), 'mulai' => $mulai->toDateTimeString(), 'rencana_kembali' => $kembali->toDateTimeString()],
            message: "Izin {$santri->nama} diajukan, menunggu persetujuan.",
        );
    }
}
