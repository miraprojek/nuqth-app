<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusIzinSantri;
use App\Models\IzinSantri;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menyetujui, menolak, atau membatalkan izin santri (SPEC §6.4). R2: menyangkut keberadaan santri.
 * Persetujuan memberi nomor surat, mis. 004/PP-DN/IZN/XII/2026.
 *
 * Input: izin_id, keputusan (setujui|tolak|batal), alasan (wajib untuk tolak/batal).
 */
final class PutuskanIzinSantri extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Putuskan izin '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'izin_santri.putuskan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, IzinSantri::class, self::id($input, 'izin_id'));
    }

    public function rules(array $input): array
    {
        return [
            'izin_id' => ['required', 'integer', 'exists:izin_santri,id'],
            'keputusan' => ['required', Rule::in(['setujui', 'tolak', 'batal'])],
            'alasan' => ['nullable', 'required_unless:keputusan,setujui', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $izin = IzinSantri::query()->withoutGlobalScopes()->with('santri')->findOrFail((int) $input['izin_id']);
        $keputusan = (string) $input['keputusan'];

        $boleh = match ($keputusan) {
            'setujui', 'tolak' => $izin->status === StatusIzinSantri::Diajukan,
            default => in_array($izin->status, [StatusIzinSantri::Diajukan, StatusIzinSantri::Disetujui], true),
        };

        if (! $boleh) {
            throw ValidationException::withMessages(['keputusan' => "Izin berstatus \"{$izin->status->getLabel()}\" tidak dapat di{$keputusan}."]);
        }

        $data = match ($keputusan) {
            'setujui' => ['status' => StatusIzinSantri::Disetujui, 'nomor' => $this->nomorSurat()],
            'tolak' => ['status' => StatusIzinSantri::Ditolak, 'alasan_tolak' => $input['alasan']],
            default => ['status' => StatusIzinSantri::Batal, 'alasan_tolak' => $input['alasan']],
        };

        [$before, $after] = $this->ubahModel($izin, [...$data, 'diputuskan_oleh' => $actor->userId, 'diputuskan_pada' => now()]);

        return ActionResult::ok(
            data: ['id' => $izin->id, 'status' => $izin->status->value, 'nomor' => $izin->nomor],
            subject: $izin,
            before: $before,
            after: $after,
            message: "Izin {$izin->santri->nama}: {$izin->status->getLabel()}".($izin->nomor ? " (nomor {$izin->nomor})" : '').'.',
        );
    }

    /** Urut per tahun, mis. 004/PP-DN/IZN/XII/2026. */
    private function nomorSurat(): string
    {
        $tgl = Carbon::now();
        $urut = IzinSantri::query()->withoutGlobalScopes()->whereNotNull('nomor')->whereYear('diputuskan_pada', $tgl->year)->count() + 1;
        $kode = (string) (pengaturan('pondok.kode_surat') ?: 'PP');
        $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$tgl->month - 1];

        do {
            $nomor = sprintf('%03d/%s/IZN/%s/%d', $urut++, $kode, $romawi, $tgl->year);
        } while (IzinSantri::query()->withoutGlobalScopes()->where('nomor', $nomor)->exists());

        return $nomor;
    }
}
