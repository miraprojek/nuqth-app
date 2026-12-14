<?php

namespace App\Actions\Asrama;

use App\Actions\Action;
use App\Actions\Asrama\Concerns\CakupanAsrama;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisIzinSantri;
use App\Enums\SesiAsrama;
use App\Enums\StatusPresensiAsrama;
use App\Models\Kamar;
use App\Models\PresensiAsrama;
use App\Queries\IzinBerjalan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Presensi malam/subuh satu kamar (SPEC §6.7 Asrama). Santri dengan izin pulang/keluar/sakit yang berjalan
 * otomatis berstatus pulang/izin/sakit (izin dari alur Fase 3A, D-065). Mengisi ulang = memperbarui.
 * Musyrif hanya kamar binaannya; lebih dari 7 hari lalu butuh `asrama.kelola`. R1.
 *
 * Input: kamar_id, tanggal, sesi, entri[{santri_id, status, keterangan?}].
 */
final class CatatPresensiAsrama extends Action
{
    use CakupanAsrama;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Presensi asrama';
    }

    public function permission(): string
    {
        return 'asrama.presensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || ! $this->bolehBinaKamar($actor, self::id($input, 'kamar_id'))) {
            return false;
        }

        $tanggal = $input['tanggal'] ?? null;

        return ! is_string($tanggal) || strtotime($tanggal) === false || $actor->isSystem() || $actor->can('asrama.kelola')
            || Carbon::parse($tanggal)->greaterThanOrEqualTo(today()->subDays(7));
    }

    public function rules(array $input): array
    {
        return [
            'kamar_id' => ['required', 'integer', 'exists:kamar,id,deleted_at,NULL'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'sesi' => ['required', Rule::enum(SesiAsrama::class)],
            'entri' => ['required', 'array', 'min:1', 'max:100'],
            'entri.*.santri_id' => ['required', 'integer', 'distinct'],
            'entri.*.status' => ['required', Rule::enum(StatusPresensiAsrama::class)],
            'entri.*.keterangan' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kamar = Kamar::query()->findOrFail((int) $input['kamar_id']);
        $tanggal = Carbon::parse((string) $input['tanggal'])->startOfDay();
        $sesi = SesiAsrama::from((string) $input['sesi']);
        $penghuni = $kamar->penghuni()
            ->where('mulai', '<=', $tanggal)
            ->where(fn ($q) => $q->whereNull('selesai')->orWhere('selesai', '>=', $tanggal))
            ->pluck('santri_id')->map(fn ($id): int => (int) $id)->all();

        $entri = collect((array) $input['entri'])->keyBy(fn (array $e): int => (int) $e['santri_id']);
        $asing = array_diff($entri->keys()->all(), $penghuni);

        if ($asing !== []) {
            throw ValidationException::withMessages(['entri' => 'Ada '.mb_strtolower(istilah('santri')).' yang bukan penghuni kamar '.$kamar->nama.' pada tanggal itu.']);
        }

        // Jam acuan sesi: malam 21.00, subuh 04.30.
        $acuan = $sesi === SesiAsrama::Malam ? $tanggal->copy()->setTime(21, 0) : $tanggal->copy()->setTime(4, 30);
        $izin = app(IzinBerjalan::class)->untukRentang($entri->keys()->all(), $acuan, $acuan->copy()->addMinute(), false);

        $hitung = array_fill_keys(array_map(fn (StatusPresensiAsrama $s): string => $s->value, StatusPresensiAsrama::cases()), 0);
        $otomatis = 0;

        foreach ($entri as $santriId => $e) {
            $status = StatusPresensiAsrama::from((string) $e['status']);
            $i = $izin->get($santriId);

            if ($i !== null && $status === StatusPresensiAsrama::Alpa) {
                $status = match ($i->jenis) {
                    JenisIzinSantri::Pulang => StatusPresensiAsrama::Pulang,
                    JenisIzinSantri::Sakit => StatusPresensiAsrama::Sakit,
                    default => StatusPresensiAsrama::Izin,
                };
                $otomatis++;
            }

            PresensiAsrama::query()->updateOrCreate(
                ['santri_id' => $santriId, 'tanggal' => $tanggal->toDateString(), 'sesi' => $sesi->value],
                [
                    'kamar_id' => $kamar->id,
                    'status' => $status,
                    'keterangan' => ($e['keterangan'] ?? null) ?: null,
                    'izin_santri_id' => $i?->id,
                    'dicatat_oleh' => $actor->userId,
                ],
            );
            $hitung[$status->value]++;
        }

        $belum = count(array_diff($penghuni, $entri->keys()->all()));

        return ActionResult::ok(
            data: ['kamar_id' => $kamar->id, 'rekap' => $hitung, 'belum_diabsen' => $belum],
            subject: $kamar,
            before: [],
            after: ['tanggal' => $tanggal->toDateString(), 'sesi' => $sesi->value, 'rekap' => $hitung],
            warnings: [
                ...($otomatis > 0 ? ["{$otomatis} status alpa diganti otomatis sesuai izin yang berjalan."] : []),
                ...($belum > 0 ? ["{$belum} penghuni belum diabsen."] : []),
                ...($hitung['alpa'] > 0 ? ["{$hitung['alpa']} ".mb_strtolower(istilah('santri')).' tidak di kamar tanpa keterangan.'] : []),
            ],
            message: "Presensi {$sesi->getLabel()} kamar {$kamar->nama} tersimpan.",
        );
    }
}
