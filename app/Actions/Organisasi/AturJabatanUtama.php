<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPenugasan;
use App\Models\PenugasanPengurus;
use Illuminate\Validation\Rule;

/** Jadikan satu penugasan sebagai jabatan utama; jabatan lain pegawai itu di masa yang sama menjadi rangkap (D-220). R1. */
final class AturJabatanUtama extends Action
{
    use CakupanUnit, MengaturPenugasan;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur jabatan utama';
    }

    public function permission(): string
    {
        return 'organisasi.tugaskan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PenugasanPengurus::class, self::id($input, 'penugasan_id'));
    }

    public function rules(array $input): array
    {
        return ['penugasan_id' => ['required', 'integer', Rule::exists('penugasan_pengurus', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $this->kunciPegawai([PenugasanPengurus::query()->findOrFail((int) $input['penugasan_id'])->pegawai_id]);
        $p = PenugasanPengurus::query()->with(['jabatan', 'masa'])->lockForUpdate()->findOrFail((int) $input['penugasan_id']);
        $this->pastikanTerbuka($p->masa);

        if ($p->status !== StatusPenugasan::Aktif || $p->is_utama) {
            return ActionResult::rejected($p->is_utama ? 'Jabatan ini sudah menjadi jabatan utama.' : 'Penugasan ini tidak aktif lagi.');
        }

        $lama = PenugasanPengurus::query()->with('jabatan')->where('kunci_utama', "{$p->masa_khidmat_id}-{$p->pegawai_id}")->lockForUpdate()->first();
        $lama?->update(['is_utama' => false]);
        $p->update(['is_utama' => true]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['jabatan_utama' => $lama?->jabatan->jabatan], after: ['jabatan_utama' => $p->jabatan->jabatan],
            message: "Jabatan utama sekarang {$p->jabatan->jabatan}.");
    }
}
