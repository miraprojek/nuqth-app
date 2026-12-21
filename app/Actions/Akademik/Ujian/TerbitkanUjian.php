<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ModeUjian;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusPeserta;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menerbitkan ujian: membuat token ujian dan peserta (semua santri aktif kelas peserta) beserta kode
 * akses pribadi untuk kartu peserta CBT (D-060). R1.
 */
final class TerbitkanUjian extends Action
{
    use AksesUjian;

    /** Tanpa karakter mirip (0/O, 1/I/L). */
    public const ABJAD = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Terbitkan ujian';
    }

    public function permission(): string
    {
        return 'ujian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', Rule::exists('ujian', 'id')->whereNull('bank_soal_id')->whereNull('deleted_at')]];
    }

    public static function acak(int $panjang): string
    {
        $hasil = '';

        for ($i = 0; $i < $panjang; $i++) {
            $hasil .= self::ABJAD[random_int(0, strlen(self::ABJAD) - 1)];
        }

        return $hasil;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->findOrFail($input['ujian_id']);

        if ($ujian->status !== StatusUjian::Draft) {
            throw ValidationException::withMessages(['ujian_id' => 'Ujian sudah diterbitkan.']);
        }

        if ($ujian->mode === ModeUjian::Cbt && ! $ujian->butir()->exists()) {
            throw ValidationException::withMessages(['ujian_id' => 'Ujian CBT belum memiliki soal.']);
        }

        $anggota = DB::table('ujian_kelas')
            ->join('kelas_santri', 'kelas_santri.kelas_id', '=', 'ujian_kelas.kelas_id')
            ->join('santri', 'santri.id', '=', 'kelas_santri.santri_id')
            ->where('ujian_kelas.ujian_id', $ujian->id)
            ->where('kelas_santri.status', StatusKelasSantri::Aktif->value)
            ->whereNull('santri.deleted_at')
            ->get(['kelas_santri.santri_id', 'kelas_santri.kelas_id']);

        if ($anggota->isEmpty()) {
            throw ValidationException::withMessages(['ujian_id' => 'Kelas peserta belum memiliki '.istilah('santri').' aktif.']);
        }

        foreach ($anggota->unique('santri_id') as $a) {
            UjianPeserta::query()->firstOrCreate(
                ['ujian_id' => $ujian->id, 'santri_id' => (int) $a->santri_id],
                ['kelas_id' => (int) $a->kelas_id, 'kode_akses' => self::acak(6), 'status' => StatusPeserta::Belum],
            );
        }

        $ujian->fill(['status' => StatusUjian::Terbit, 'token' => self::acak(6)])->save();
        DB::table('soal')->whereIn('id', $ujian->butir()->pluck('soal_id'))->increment('jumlah_dipakai');

        return ActionResult::ok(
            data: ['id' => $ujian->id, 'peserta' => $anggota->unique('santri_id')->count()],
            subject: $ujian,
            before: ['status' => StatusUjian::Draft->value],
            after: ['status' => StatusUjian::Terbit->value, 'peserta' => $anggota->unique('santri_id')->count()],
            message: "Ujian {$ujian->judul} diterbitkan.",
        );
    }
}
