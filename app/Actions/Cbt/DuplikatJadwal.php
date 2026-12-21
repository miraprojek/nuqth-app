<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use App\Support\AksesKelas;

/** Menyalin pengaturan jadwal CBT menjadi draf baru, tanpa peserta, pengawas, dan hasil. R1. */
final class DuplikatJadwal extends Action
{
    use KelolaJadwal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Duplikat jadwal CBT';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()], 'judul' => ['required', 'string', 'max:150']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $asal = Ujian::query()->withoutGlobalScopes()->with('kelas')->findOrFail($input['ujian_id']);
        $baru = Ujian::query()->create([
            ...$asal->only([...Ujian::KOLOM, ...Ujian::KOLOM_CBT]),
            'judul' => $input['judul'],
            'status' => StatusUjian::Draft,
            'pegawai_id' => $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId),
        ]);

        foreach ($asal->kelas as $k) {
            $baru->kelas()->create($k->only(['kelas_id', 'mapel_kelas_id']));
        }

        return ActionResult::ok(data: ['id' => $baru->id], subject: $baru, before: [], after: ['disalin_dari' => $asal->id, 'judul' => $baru->judul], message: "Jadwal disalin sebagai draf {$baru->judul}. Perbarui waktu sesinya sebelum diaktifkan.");
    }
}
