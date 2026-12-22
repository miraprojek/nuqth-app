<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KehadiranUjian;
use App\Enums\StatusGiliran;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Finalisasi majelis lisan oleh ketua atau panitia (Tahap 12C-2, D-158): semua peserta hadir harus bernilai; yang
 * belum tampil dicatat alpa bila `tandai_alpa`. Setelah final, nilai & antrean terkunci. R2.
 *
 * Input: ujian_lisan_majelis_id, tandai_alpa? (bawaan true).
 */
final class FinalkanMajelis extends AksiMajelis
{
    protected bool $khususKetua = true;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Finalkan majelis ujian lisan';
    }

    public function rules(array $input): array
    {
        return ['ujian_lisan_majelis_id' => ['required', 'integer', 'exists:ujian_lisan_majelis,id'], 'tandai_alpa' => ['sometimes', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $m = UjianLisanMajelis::query()->with(['event', 'pos', 'kelompok'])->lockForUpdate()->findOrFail($input['ujian_lisan_majelis_id']);
        self::pastikanTerbuka($m);
        $giliran = UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $m->id)->get();
        $tanpaNilai = $giliran->filter(fn (UjianLisanGiliran $g): bool => in_array($g->kehadiran, [KehadiranUjian::Hadir, KehadiranUjian::Terlambat], true) && $g->nilai === null);

        if ($tanpaNilai->isNotEmpty()) {
            throw ValidationException::withMessages(['ujian_lisan_majelis_id' => $tanpaNilai->count().' peserta hadir belum bernilai.']);
        }

        $sisa = $giliran->filter(fn (UjianLisanGiliran $g): bool => $g->kehadiran === null);

        if ($sisa->isNotEmpty() && ! ($input['tandai_alpa'] ?? true)) {
            throw ValidationException::withMessages(['ujian_lisan_majelis_id' => $sisa->count().' peserta belum tampil.']);
        }

        foreach ($sisa as $g) {
            $g->update(['kehadiran' => KehadiranUjian::Alpa, 'status' => StatusGiliran::Selesai]);
        }

        $m->forceFill(['final_pada' => Carbon::now(), 'final_oleh' => $actor->userId])->save();
        $nama = "{$m->pos->kode} · {$m->kelompok->nama}";

        return ActionResult::ok(data: ['id' => $m->id, 'alpa_otomatis' => $sisa->count()], subject: $m, before: ['final_pada' => null],
            after: ['final_pada' => $m->final_pada->toDateTimeString(), 'alpa_otomatis' => $sisa->count()], message: "Majelis {$nama} difinalkan.");
    }
}
