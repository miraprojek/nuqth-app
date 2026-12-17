<?php

namespace App\Actions\Komunikasi\Pengumuman;

use App\Actions\Action;
use App\Actions\Agent\DapatDiurungkan;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\JejakAudit;
use App\Agent\Risk;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusLayanan;
use App\Models\Pengumuman;
use Illuminate\Validation\Rule;

/**
 * Buat/ubah draf pengumuman bertarget (SPEC §6.12). Pengumuman yang sudah tayang tidak dapat diubah. R1.
 *
 * Input: pengumuman_id?, judul, isi, target{peran[], unit_ids[], kelas_ids[], wali}, kanal[], tayang_mulai?, tayang_selesai?, tampil_layar?, unit_id?
 */
final class SimpanPengumuman extends Action implements DapatDiurungkan
{
    use CakupanUnit, MengubahModel;

    public const KOLOM = ['judul', 'isi', 'target', 'kanal', 'tayang_mulai', 'tayang_selesai', 'tampil_layar', 'unit_id'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan pengumuman';
    }

    public function permission(): string
    {
        return 'pengumuman.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'pengumuman_id' => ['nullable', 'integer', 'exists:pengumuman,id'],
            'judul' => ['required', 'string', 'max:150'],
            'isi' => ['required', 'string', 'max:5000'],
            'target' => ['required', 'array'],
            'target.peran' => ['nullable', 'array'],
            'target.peran.*' => ['string', Rule::in(array_keys((array) config('nuqth_izin.peran')))],
            'target.unit_ids' => ['nullable', 'array'],
            'target.unit_ids.*' => ['integer', 'exists:units,id'],
            'target.kelas_ids' => ['nullable', 'array'],
            'target.kelas_ids.*' => ['integer', 'exists:kelas,id'],
            'target.wali' => ['sometimes', 'boolean'],
            'kanal' => ['required', 'array', 'min:1'],
            'kanal.*' => [Rule::enum(KanalNotifikasi::class)],
            'tayang_mulai' => ['nullable', 'date'],
            'tayang_selesai' => ['nullable', 'date', 'after:tayang_mulai'],
            'tampil_layar' => ['sometimes', 'boolean'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $target = $input['target'];

        if (($target['peran'] ?? []) === [] && ! (bool) ($target['wali'] ?? false)) {
            return ActionResult::rejected('Pilih minimal satu peran penerima atau centang wali santri.');
        }

        $data = array_intersect_key($input, array_flip(self::KOLOM));
        $data['target'] = ['peran' => array_values($target['peran'] ?? []), 'unit_ids' => array_map('intval', $target['unit_ids'] ?? []),
            'kelas_ids' => array_map('intval', $target['kelas_ids'] ?? []), 'wali' => (bool) ($target['wali'] ?? false)];
        $data['kanal'] = array_values(array_unique([KanalNotifikasi::InApp->value, ...$input['kanal']]));

        if (isset($input['pengumuman_id'])) {
            $p = Pengumuman::query()->lockForUpdate()->findOrFail((int) $input['pengumuman_id']);

            if ($p->status !== StatusLayanan::Draf) {
                return ActionResult::rejected('Pengumuman yang sudah diterbitkan/terjadwal tidak dapat diubah.');
            }

            [$before, $after] = $this->ubahModel($p, $data);

            return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: 'Draf pengumuman diperbarui.');
        }

        $p = Pengumuman::query()->create([...$data, 'status' => StatusLayanan::Draf, 'status_wa' => 'belum']);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['judul' => $p->judul, 'target' => $p->target, 'kanal' => $p->kanal],
            message: 'Draf pengumuman disimpan.');
    }

    /** Urungkan oleh agent pembuatnya ≤ 24 jam (D-126): draf baru dibatalkan; draf yang diubah dikembalikan ke isi sebelumnya. */
    public function urungkan(JejakAudit $audit, Actor $actor): ActionResult
    {
        $p = Pengumuman::query()->findOrFail((int) $audit->subjectId);

        if ($p->status !== StatusLayanan::Draf) {
            return ActionResult::rejected('Pengumuman sudah diterbitkan; tidak dapat diurungkan.');
        }

        if ($audit->before === []) {
            $p->forceFill(['status' => StatusLayanan::Dibatalkan])->save();

            return ActionResult::ok(data: ['id' => $p->id, 'status' => 'dibatalkan'], subject: $p, before: ['status' => 'draf'], after: ['status' => 'dibatalkan'],
                message: 'Draf pengumuman dibatalkan.');
        }

        [$before, $after] = $this->ubahModel($p, array_intersect_key($audit->before, array_flip(self::KOLOM)));

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: $after, message: 'Draf pengumuman dikembalikan ke isi sebelumnya.');
    }
}
