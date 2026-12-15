<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKalender;
use App\Enums\MetodeAbsen;
use App\Models\KalenderEvent;
use App\Models\KedatanganSantri;
use App\Models\Santri;
use App\Queries\KedatanganLibur;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Petugas mencatat kedatangan santri setelah libur secara manual (SPEC §6.4). R1.
 * Terlambat = setelah hari terakhir libur pukul `absensi.jam_batas_kedatangan`.
 *
 * Input: santri_id, kalender_event_id? (bawaan: libur yang sedang masa kedatangan), waktu? (≤ sekarang), keterangan?.
 */
final class CatatKedatanganSantri extends Action
{
    use CakupanUnit;

    public function __construct(private readonly KedatanganLibur $kedatangan) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat kedatangan '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'kedatangan.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'kalender_event_id' => ['nullable', 'integer', 'exists:kalender_events,id'],
            'waktu' => ['nullable', 'date', 'before_or_equal:now'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail((int) $input['santri_id']);
        $waktu = isset($input['waktu']) ? CarbonImmutable::parse((string) $input['waktu']) : CarbonImmutable::now();

        $libur = isset($input['kalender_event_id'])
            ? KalenderEvent::query()->withoutGlobalScopes()->find((int) $input['kalender_event_id'])
            : $this->kedatangan->liburAktif($santri->unit_id, $waktu);

        if ($libur === null || $libur->jenis !== JenisKalender::Libur || ($libur->unit_id !== null && $libur->unit_id !== $santri->unit_id)) {
            throw ValidationException::withMessages(['kalender_event_id' => 'Tidak ada libur yang sesuai untuk dicatat kedatangannya.']);
        }

        $ada = KedatanganSantri::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('kalender_event_id', $libur->id)->first();

        if ($ada !== null) {
            throw ValidationException::withMessages(['santri_id' => "{$santri->nama} sudah tercatat datang {$ada->waktu_datang->format('d/m/Y H.i')}."]);
        }

        $terlambat = $this->kedatangan->terlambat($libur, $waktu);
        $baris = KedatanganSantri::query()->create([
            'santri_id' => $santri->id,
            'unit_id' => $santri->unit_id,
            'kalender_event_id' => $libur->id,
            'waktu_datang' => $waktu,
            'terlambat' => $terlambat,
            'metode' => MetodeAbsen::Manual,
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
            'kanal' => $actor->channel->value,
            'dicatat_oleh' => $actor->userId,
        ]);

        return ActionResult::ok(
            data: ['id' => $baris->id, 'terlambat' => $terlambat],
            subject: $baris,
            before: [],
            after: ['santri_id' => $santri->id, 'libur' => $libur->judul, 'waktu_datang' => $waktu->format('Y-m-d H:i'), 'terlambat' => $terlambat],
            warnings: $terlambat ? ["{$santri->nama} terlambat datang."] : [],
            message: "{$santri->nama} tercatat datang {$waktu->format('d/m H.i')}".($terlambat ? ' (terlambat).' : '.'),
        );
    }
}
