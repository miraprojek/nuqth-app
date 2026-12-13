<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Actions\Akun\MenargetkanAkun;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menonaktifkan/mengaktifkan pegawai. Menonaktifkan juga menonaktifkan akunnya dan mengakhiri
 * sesinya; ditolak bila masih menjadi wali kelas pada tahun ajaran yang belum ditutup. R3.
 */
final class UbahStatusPegawai extends Action
{
    use CakupanUnit, MenargetkanAkun;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah status pegawai';
    }

    public function permission(): string
    {
        return 'pegawai.nonaktifkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'pegawai_id');
        $userId = $id === null ? null : Pegawai::query()->withoutGlobalScopes()->whereKey($id)->value('user_id');

        return parent::authorize($actor, $input)
            && $this->bolehUnitTarget($actor, Pegawai::class, $id)
            && $actor->userId !== $userId;
    }

    public function rules(array $input): array
    {
        return [
            'pegawai_id' => ['required', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'is_aktif' => ['required', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = Pegawai::query()->withoutGlobalScopes()->with('user')->findOrFail($input['pegawai_id']);
        $aktif = (bool) $input['is_aktif'];

        if ($pegawai->is_aktif === $aktif) {
            return ActionResult::ok(data: ['id' => $pegawai->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        $user = $pegawai->user;

        if (! $aktif) {
            $perwalian = Kelas::query()->withoutGlobalScopes()->whereNull('kelas.deleted_at')
                ->join('tahun_ajaran', 'tahun_ajaran.id', '=', 'kelas.tahun_ajaran_id')
                ->whereNull('tahun_ajaran.ditutup_pada')
                ->where('kelas.wali_kelas_id', $pegawai->id)
                ->pluck('kelas.nama');

            if ($perwalian->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'pegawai_id' => 'Masih menjadi wali kelas '.$perwalian->implode(', ').'. Ganti wali kelas lebih dulu.',
                ]);
            }

            $this->pastikanBukanSuperAdminTerakhir($user, 'pegawai_id');
        }

        $pegawai->update(['is_aktif' => $aktif]);
        $user->update(['status' => $aktif ? User::STATUS_AKTIF : User::STATUS_NONAKTIF]);

        if (! $aktif) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return ActionResult::ok(
            data: ['id' => $pegawai->id, 'is_aktif' => $aktif],
            subject: $pegawai,
            before: ['is_aktif' => ! $aktif, 'status_akun' => $aktif ? User::STATUS_NONAKTIF : User::STATUS_AKTIF],
            after: ['is_aktif' => $aktif, 'status_akun' => $user->status],
            message: $aktif ? "Pegawai {$user->name} diaktifkan." : "Pegawai {$user->name} dinonaktifkan.",
        );
    }
}
