<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KegiatanAlumni;
use App\Models\Alumni;
use App\Models\TracerStudy;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Tambah/ubah satu riwayat kuliah atau kerja alumni, oleh petugas atau alumni sendiri dari Portal (Tahap 12D-2). R1. Kegiatan yang masih berjalan ikut memperbarui profil alumni. */
final class SimpanRiwayatTracer extends Action
{
    use MilikAlumni;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan riwayat alumni';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem() || $actor->can('alumni.kelola') || ($actor->can('portal.tracer') && $this->alumniSendiri($actor, self::id($input, 'alumni_id')));
    }

    public function rules(array $input): array
    {
        return [
            'alumni_id' => ['required', 'integer', 'exists:alumni,id,deleted_at,NULL'],
            'riwayat_id' => ['nullable', 'integer', Rule::exists('tracer_study', 'id')->where('alumni_id', self::id($input, 'alumni_id'))->whereNull('deleted_at')],
            'kegiatan' => ['required', Rule::enum(KegiatanAlumni::class)],
            'instansi' => ['required', 'string', 'max:191'],
            'bidang' => ['nullable', 'string', 'max:150'],
            'kota' => ['nullable', 'string', 'max:100'],
            'mulai' => ['required', 'date', 'before_or_equal:today'],
            'selesai' => ['nullable', 'date', 'after_or_equal:mulai'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $a = Alumni::query()->lockForUpdate()->findOrFail((int) $input['alumni_id']);
        $r = isset($input['riwayat_id']) ? TracerStudy::query()->findOrFail((int) $input['riwayat_id']) : new TracerStudy(['alumni_id' => $a->id, 'sumber' => $actor->userId !== null && $a->user_id === $actor->userId ? 'portal' : 'admin']);
        $sebelum = $r->exists ? $r->only(['kegiatan', 'instansi', 'bidang', 'kota', 'mulai', 'selesai']) : [];
        $r->fill([...['bidang' => null, 'kota' => null, 'selesai' => null], ...Arr::only($input, ['kegiatan', 'instansi', 'bidang', 'kota', 'mulai', 'selesai'])])->save();
        $kini = $a->riwayat()->whereNull('selesai')->first();

        if ($kini !== null) {
            $a->fill(['kegiatan' => $kini->kegiatan, 'instansi' => $kini->instansi, 'kota' => $kini->kota ?? $a->kota])->save();
        }

        return ActionResult::ok(data: ['id' => $r->id], subject: $r, before: $sebelum, after: $r->only(['kegiatan', 'instansi', 'bidang', 'kota', 'mulai', 'selesai']), message: 'Riwayat tersimpan.');
    }
}
