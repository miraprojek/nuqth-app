<?php

namespace App\Actions\Santri\Kesiswaan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKehadiran;
use App\Models\Ekskul;
use App\Models\EkskulPresensi;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Presensi pertemuan ekskul. Pembina hanya ekskul binaannya (D-066). Mengisi ulang = memperbarui. R1.
 *
 * Input: ekskul_id, tanggal, entri[{santri_id, status (hadir|izin|sakit|alpa)}].
 */
final class CatatPresensiEkskul extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Presensi ekstrakurikuler';
    }

    public function permission(): string
    {
        return 'ekskul.presensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && self::bolehEkskul($actor, self::id($input, 'ekskul_id'));
    }

    public static function bolehEkskul(Actor $actor, ?int $ekskulId): bool
    {
        $ekskul = $ekskulId === null ? null : Ekskul::query()->withoutGlobalScopes(['unit', 'kelas'])->find($ekskulId);

        if ($ekskul === null) {
            return true;
        }

        $dibina = AksesPembinaan::ekskul($actor);

        return $dibina !== null ? in_array($ekskul->id, $dibina, true) : ($ekskul->unit_id === null || AksesUnit::boleh($actor, $ekskul->unit_id));
    }

    public function rules(array $input): array
    {
        return [
            'ekskul_id' => ['required', 'integer', 'exists:ekskul,id,deleted_at,NULL'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'entri' => ['required', 'array', 'min:1', 'max:300'],
            'entri.*.santri_id' => ['required', 'integer', 'distinct'],
            'entri.*.status' => ['required', Rule::in([StatusKehadiran::Hadir->value, StatusKehadiran::Izin->value, StatusKehadiran::Sakit->value, StatusKehadiran::Alpa->value])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ekskul = Ekskul::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['ekskul_id']);
        $anggota = $ekskul->anggotaAktif()->pluck('santri_id')->map(fn ($id): int => (int) $id)->all();
        $entri = collect((array) $input['entri']);

        if (array_diff($entri->pluck('santri_id')->map(fn ($id): int => (int) $id)->all(), $anggota) !== []) {
            throw ValidationException::withMessages(['entri' => 'Ada '.mb_strtolower(istilah('santri')).' yang bukan anggota aktif ekskul ini.']);
        }

        $tanggal = Carbon::parse((string) $input['tanggal'])->toDateString();
        $hadir = 0;

        foreach ($entri as $e) {
            EkskulPresensi::query()->updateOrCreate(
                ['ekskul_id' => $ekskul->id, 'santri_id' => (int) $e['santri_id'], 'tanggal' => $tanggal],
                ['status' => $e['status']],
            );
            $hadir += $e['status'] === StatusKehadiran::Hadir->value ? 1 : 0;
        }

        return ActionResult::ok(
            data: ['ekskul_id' => $ekskul->id, 'hadir' => $hadir, 'jumlah' => $entri->count()],
            subject: $ekskul,
            before: [],
            after: ['tanggal' => $tanggal, 'hadir' => $hadir, 'jumlah' => $entri->count()],
            message: "Presensi {$ekskul->nama} {$tanggal}: {$hadir}/{$entri->count()} hadir.",
        );
    }
}
