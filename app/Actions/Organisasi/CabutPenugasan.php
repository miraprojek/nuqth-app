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

/** Cabut penugasan sehingga posisinya kosong; bila yang dicabut jabatan utama, rangkap tertua menjadi utama (D-220). R2. */
final class CabutPenugasan extends Action
{
    use CakupanUnit, MengaturPenugasan;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Cabut penugasan pengurus';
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
        return [
            'penugasan_id' => ['required', 'integer', Rule::exists('penugasan_pengurus', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $this->kunciPegawai([PenugasanPengurus::query()->findOrFail((int) $input['penugasan_id'])->pegawai_id]);
        $p = PenugasanPengurus::query()->with(['jabatan', 'masa', 'pegawai.user'])->lockForUpdate()->findOrFail((int) $input['penugasan_id']);
        $this->pastikanTerbuka($p->masa);

        if ($p->status !== StatusPenugasan::Aktif) {
            return ActionResult::rejected('Penugasan ini tidak aktif lagi.');
        }

        $p->update(['status' => StatusPenugasan::Dicabut, 'selesai_at' => max(today()->toDateString(), $p->mulai_at->toDateString()), 'alasan' => $input['alasan']]);
        $this->rapikanUtama($p->masa_khidmat_id, $p->pegawai_id);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['status' => 'aktif', 'jabatan' => $p->jabatan->jabatan], after: ['status' => 'dicabut', 'alasan' => $input['alasan']],
            message: "Penugasan {$p->pegawai->nama()} sebagai {$p->jabatan->jabatan} dicabut.");
    }
}
