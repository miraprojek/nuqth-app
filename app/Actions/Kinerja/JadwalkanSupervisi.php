<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSupervisi;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Supervisi;
use App\Models\SupervisiInstrumen;
use Illuminate\Validation\Rule;

/** Jadwalkan supervisi akademik seorang ustadz (SPEC §6.8). R1. */
final class JadwalkanSupervisi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Jadwalkan supervisi';
    }

    public function permission(): string
    {
        return 'kinerja.supervisi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'))
            && $this->bolehUnitTarget($actor, Pegawai::class, self::id($input, 'pegawai_id'));
    }

    public function rules(array $input): array
    {
        return [
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'supervisi_instrumen_id' => ['required', 'integer', Rule::exists('supervisi_instrumen', 'id')->where('is_aktif', true)->whereNull('deleted_at')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelas,id'],
            'mapel_kelas_id' => ['nullable', 'integer', 'exists:mapel_kelas,id'],
            'supervisor_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = isset($input['kelas_id']) ? Kelas::query()->withoutGlobalScopes()->find((int) $input['kelas_id']) : null;
        $instrumen = SupervisiInstrumen::query()->withoutGlobalScopes()->findOrFail((int) $input['supervisi_instrumen_id']);
        $pegawai = Pegawai::query()->withoutGlobalScopes()->findOrFail((int) $input['pegawai_id']);

        $s = Supervisi::query()->create([
            'unit_id' => $kelas->unit_id ?? $instrumen->unit_id ?? $pegawai->unit_id,
            'pegawai_id' => $pegawai->id,
            'supervisi_instrumen_id' => $instrumen->id,
            'supervisor_id' => $input['supervisor_id'] ?? $actor->userId,
            'kelas_id' => $kelas?->id,
            'mapel_kelas_id' => $input['mapel_kelas_id'] ?? null,
            'tanggal' => $input['tanggal'],
            'status' => StatusSupervisi::Terjadwal,
        ]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['pegawai_id' => $pegawai->id, 'tanggal' => $input['tanggal']],
            message: 'Supervisi '.$pegawai->nama().' dijadwalkan '.$s->tanggal->translatedFormat('j F Y').'.');
    }
}
