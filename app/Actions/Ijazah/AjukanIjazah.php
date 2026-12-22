<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Ijazah\Concerns\MemeriksaPengajuan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisIjazah;
use App\Enums\Jenjang;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusPengajuanIjazah;
use App\Enums\TipeRombel;
use App\Models\Ijazah;
use App\Models\IjazahClearance;
use App\Models\IjazahPengajuan;
use App\Models\KelasSantri;
use App\Models\Santri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mengajukan ijazah pondok untuk santri yang lulus (Tahap 12D-2). R1. Syarat langsung dihitung; pengajuan yang tertahan tetap boleh dibuat. */
final class AjukanIjazah extends Action
{
    use MemeriksaPengajuan;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan ijazah pondok';
    }

    public function permission(): string
    {
        return 'ijazah.ajukan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return $this->ajukan($actor, (int) $input['santri_id'], 'admin', $input['catatan'] ?? null);
    }

    /** Dipakai juga oleh pengajuan dari Portal, yang memeriksa kepemilikannya sendiri. */
    public function ajukan(Actor $actor, int $santriId, string $asal, ?string $catatan): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($santriId);
        $lulus = KelasSantri::query()->where('santri_id', $santri->id)->where('tipe_rombel', TipeRombel::PondokTmi->value)->where('status', StatusKelasSantri::Lulus->value)
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()->with(['unit' => fn ($u) => $u->withoutGlobalScopes()])])->latest('selesai')->first();
        $unit = $lulus?->kelas->unit;

        if ($unit === null || $unit->jenjang !== Jenjang::Tmi) {
            throw ValidationException::withMessages(['santri_id' => 'Ijazah pondok hanya untuk '.istilah('santri').' yang sudah berstatus lulus pada jalur Pondok.']);
        }

        if (Ijazah::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('unit_id', $unit->id)->where('jenis', JenisIjazah::Pondok->value)->exists()) {
            throw ValidationException::withMessages(['santri_id' => 'Ijazah pondok atas nama ini sudah terbit.']);
        }

        if (IjazahPengajuan::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('unit_id', $unit->id)
            ->whereIn('status', [StatusPengajuanIjazah::Diajukan->value, StatusPengajuanIjazah::Terverifikasi->value])->exists()) {
            throw ValidationException::withMessages(['santri_id' => 'Masih ada pengajuan ijazah yang sedang diproses.']);
        }

        $p = IjazahPengajuan::query()->create([
            'santri_id' => $santri->id, 'unit_id' => $unit->id, 'asal' => $asal, 'status' => StatusPengajuanIjazah::Diajukan,
            'diajukan_oleh' => $actor->userId, 'diajukan_pada' => now(), 'catatan' => $catatan,
        ]);
        $tertahan = $this->segarkan($p->load(['santri.wali', 'unit']))->reject(fn (IjazahClearance $c): bool => $c->lolos());

        return ActionResult::ok(
            data: ['pengajuan_id' => $p->id, 'syarat_tertahan' => $tertahan->map(fn (IjazahClearance $c): string => $c->syarat->value)->values()->all()],
            subject: $p, before: [], after: ['santri_id' => $santri->id, 'asal' => $asal, 'status' => $p->status->value],
            message: 'Pengajuan ijazah diterima dan menunggu verifikasi.',
        );
    }
}
