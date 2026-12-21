<?php

namespace App\Actions\Komunikasi\Pesan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\PesanAnggota;
use App\Models\PesanThread;
use App\Models\Santri;

/**
 * Buat/sinkronkan grup kelas: pembuat (wali kelas) = pengelola; anggota = akun wali santri & santri aktif kelas tsb.
 * Panggil ulang untuk menambahkan anggota baru. R1. Input: kelas_id, judul?
 */
final class BuatGrupKelas extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat grup kelas';
    }

    public function permission(): string
    {
        return 'pesan.grup';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return ['kelas_id' => ['required', 'integer', 'exists:kelas,id'], 'judul' => ['nullable', 'string', 'max:150']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        $t = PesanThread::query()->firstOrCreate(['jenis' => 'grup_kelas', 'kelas_id' => $kelas->id],
            ['judul' => $input['judul'] ?? "Grup {$kelas->nama}", 'unit_id' => $kelas->unit_id, 'terakhir_pada' => now()]);
        $baru = $t->wasRecentlyCreated;

        $anggota = [(int) $actor->userId => 'pengelola'];
        Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->anggotaRombel($kelas->id)->where('status', StatusSantri::Aktif->value)->with('wali')->get()
            ->each(function (Santri $s) use (&$anggota): void {
                if ($s->user_id !== null) {
                    $anggota[$s->user_id] ??= 'anggota';
                }
                foreach ($s->wali as $w) {
                    if ($w->user_id !== null) {
                        $anggota[$w->user_id] ??= 'anggota';
                    }
                }
            });

        $tambah = 0;
        foreach ($anggota as $uid => $peran) {
            $m = PesanAnggota::query()->firstOrCreate(['pesan_thread_id' => $t->id, 'user_id' => $uid], ['peran' => $peran]);
            $tambah += $m->wasRecentlyCreated ? 1 : 0;
        }

        return ActionResult::ok(data: ['id' => $t->id, 'anggota_baru' => $tambah], subject: $t, before: $baru ? [] : ['anggota' => 'sinkron'],
            after: ['kelas_id' => $kelas->id, 'anggota_baru' => $tambah], message: ($baru ? 'Grup kelas dibuat' : 'Grup kelas disinkronkan')." ({$tambah} anggota baru).");
    }
}
