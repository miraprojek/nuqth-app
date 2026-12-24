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

/** Ganti pemegang jabatan di tengah masa khidmat: penugasan lama ditandai diganti, penugasan baru merujuk yang lama (D-220). R2. */
final class GantiPengurus extends Action
{
    use CakupanUnit, MengaturPenugasan;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ganti pengurus';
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
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
            'nomor_sk' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lama = PenugasanPengurus::query()->findOrFail((int) $input['penugasan_id']);
        $jabatan = $this->kunciJabatan($lama->struktur_organisasi_id);
        $this->kunciPegawai([$lama->pegawai_id, (int) $input['pegawai_id']]);
        $lama = PenugasanPengurus::query()->with(['masa', 'pegawai.user'])->lockForUpdate()->findOrFail($lama->id);

        if ($lama->status !== StatusPenugasan::Aktif) {
            return ActionResult::rejected('Penugasan ini tidak aktif lagi.');
        }

        $baru = $this->calon((int) $input['pegawai_id']);
        $this->pastikanTerbuka($lama->masa);
        $this->pastikanDalamMasa($lama->masa, $input['tanggal'], 'tanggal');
        $this->pastikanBelumMenjabat($lama->masa, $jabatan, $baru);

        if ($input['tanggal'] < $lama->mulai_at->toDateString()) {
            return ActionResult::rejected('Tanggal penggantian mendahului mulai tugas pengurus lama.');
        }

        $lama->update(['status' => StatusPenugasan::Diganti, 'selesai_at' => $input['tanggal'], 'alasan' => $input['alasan']]);
        $p = PenugasanPengurus::query()->create([
            'unit_id' => $lama->unit_id, 'masa_khidmat_id' => $lama->masa_khidmat_id, 'struktur_organisasi_id' => $jabatan->id, 'pegawai_id' => $baru->id, 'mulai_at' => $input['tanggal'],
            'selesai_at' => $lama->masa->selesai_at, 'status' => StatusPenugasan::Aktif, 'menggantikan_id' => $lama->id, 'nomor_sk' => $input['nomor_sk'] ?? null,
        ]);
        $this->rapikanUtama($lama->masa_khidmat_id, $lama->pegawai_id);
        $this->rapikanUtama($lama->masa_khidmat_id, $baru->id);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['jabatan' => $jabatan->jabatan, 'pegawai_id' => $lama->pegawai_id], after: ['pegawai_id' => $baru->id, 'tanggal' => $input['tanggal'], 'alasan' => $input['alasan']],
            message: "{$jabatan->jabatan} beralih dari {$lama->pegawai->nama()} ke {$baru->nama()}.");
    }
}
