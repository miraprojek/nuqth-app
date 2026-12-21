<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\UjianPengawas;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Menetapkan daftar pengawas jadwal CBT per ruang (ruang kosong = semua ruang). Mengganti daftar lama. R1. */
final class TugaskanPengawas extends Action
{
    use KelolaJadwal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tugaskan pengawas CBT';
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
        return [
            'ujian_id' => ['required', 'integer', self::jadwalAda()],
            'pengawas' => ['present', 'array', 'max:100'],
            'pengawas.*.pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->where('is_aktif', true)->whereNull('deleted_at')],
            'pengawas.*.ruang_id' => ['nullable', 'integer', Rule::exists('ruang', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = self::jadwalTerkunci((int) $input['ujian_id']);
        $ruangJadwal = $ujian->peserta()->whereNotNull('ruang_id')->distinct()->pluck('ruang_id')->map(fn (mixed $id): int => (int) $id)->all();
        $lama = $ujian->pengawas()->get(['pegawai_id', 'ruang_id'])->toArray();
        $baru = [];

        foreach ($input['pengawas'] as $i => $p) {
            $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail($p['pegawai_id']);
            $akun = Actor::fromUser($pegawai->user);

            if (! $akun->can('ujian.awasi') || ! AksesUnit::boleh($akun, $ujian->unit_id)) {
                throw ValidationException::withMessages(["pengawas.{$i}.pegawai_id" => "{$pegawai->nama()} belum punya akun dengan izin mengawasi ujian di unit ini."]);
            }

            $ruangId = isset($p['ruang_id']) ? (int) $p['ruang_id'] : null;

            if ($ruangId !== null && $ruangJadwal !== [] && ! in_array($ruangId, $ruangJadwal, true)) {
                throw ValidationException::withMessages(["pengawas.{$i}.ruang_id" => 'Ruang itu tidak dipakai peserta jadwal ini.']);
            }

            $baru["{$pegawai->id}|{$ruangId}"] = ['pegawai_id' => $pegawai->id, 'ruang_id' => $ruangId];
        }

        $ujian->pengawas()->delete();

        foreach ($baru as $b) {
            UjianPengawas::query()->create(['ujian_id' => $ujian->id, ...$b, 'created_by' => $actor->userId]);
        }

        return ActionResult::ok(data: ['jumlah' => count($baru)], subject: $ujian, before: ['pengawas' => $lama], after: ['pengawas' => array_values($baru)], message: count($baru).' penugasan pengawas tersimpan.');
    }
}
