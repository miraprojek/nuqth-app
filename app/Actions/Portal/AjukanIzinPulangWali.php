<?php

namespace App\Actions\Portal;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusIzinSantri;
use App\Enums\StatusSantri;
use App\Models\IzinSantri;
use App\Models\Santri;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wali mengajukan izin pulang/keluar untuk anaknya sendiri dari Portal (SPEC §11). Status `diajukan`,
 * lalu masuk antrean persetujuan pengasuhan yang sudah ada (checker izin menunggu). R1.
 *
 * Input: santri_id, jenis (pulang|keluar), keperluan, tujuan?, penjemput, mulai, rencana_kembali (Y-m-d H:i).
 */
final class AjukanIzinPulangWali extends Action
{
    use KepemilikanPortal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan izin pulang dari portal '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'portal.izin_ajukan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->milikPortal($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'jenis' => ['required', Rule::in(['pulang', 'keluar'])],
            'keperluan' => ['required', 'string', 'min:3', 'max:255'],
            'tujuan' => ['nullable', 'string', 'max:255'],
            'penjemput' => ['required', 'string', 'min:3', 'max:150'],
            'mulai' => ['required', 'date', 'after_or_equal:today'],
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

        if ($mulai->diffInDays($kembali) > 30) {
            throw ValidationException::withMessages(['rencana_kembali' => 'Izin dari portal paling lama 30 hari; hubungi pengasuhan untuk izin lebih panjang.']);
        }

        $bentrok = IzinSantri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('santri_id', $santri->id)
            ->whereIn('status', StatusIzinSantri::nilaiBerjalan())
            ->where('mulai', '<', $kembali)->where('rencana_kembali', '>', $mulai)->first();

        if ($bentrok !== null) {
            throw ValidationException::withMessages(['mulai' => "{$santri->nama} sudah punya izin ({$bentrok->status->getLabel()}) pada rentang waktu itu."]);
        }

        $izin = IzinSantri::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'jenis' => $input['jenis'],
            'keperluan' => trim((string) $input['keperluan']),
            'tujuan' => ($input['tujuan'] ?? null) ?: null,
            'penjemput' => trim((string) $input['penjemput']),
            'mulai' => $mulai,
            'rencana_kembali' => $kembali,
            'status' => StatusIzinSantri::Diajukan,
            'diajukan_oleh' => $actor->userId,
        ]);

        return ActionResult::ok(
            data: ['id' => $izin->id],
            subject: $izin,
            before: [],
            after: ['santri_id' => $santri->id, 'jenis' => $input['jenis'], 'mulai' => $mulai->toDateTimeString(), 'rencana_kembali' => $kembali->toDateTimeString(), 'sumber' => 'portal'],
            message: "Izin {$santri->nama} terkirim dan menunggu persetujuan pengasuhan.",
        );
    }
}
