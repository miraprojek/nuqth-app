<?php

namespace App\Actions\Transkrip;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Models\NilaiUjianPraktik;
use App\Models\UjianEvent;
use App\Queries\Transkrip\NilaiKelasAkhir;
use App\Queries\Ujian\GabunganNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mengisi awal satu komponen Ujian Praktik dari nilai satu mapel di event lisan/praktik (D-187). Isian manual tidak ditimpa. R1. */
final class TarikNilaiUjianPraktik extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tarik nilai ujian praktik dari event ujian';
    }

    public function permission(): string
    {
        return 'transkrip.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'))
            && $this->bolehUnitTarget($actor, UjianEvent::class, self::id($input, 'ujian_event_id'));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->where(NilaiKelasAkhir::rombelPondok(...))->whereNull('deleted_at')],
            'komponen_id' => ['required', 'integer'],
            'ujian_event_id' => ['required', 'integer', Rule::exists('ujian_event', 'id')->whereNull('deleted_at')],
            'mapel_id' => ['required', 'integer', Rule::exists('mapel_kelas', 'mapel_id')->where('kelas_id', self::id($input, 'kelas_id'))],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        $event = UjianEvent::query()->withoutGlobalScopes()->findOrFail((int) $input['ujian_event_id']);

        if (! NilaiKelasAkhir::komponen($kelas->unit_id)->contains('id', (int) $input['komponen_id'])) {
            throw ValidationException::withMessages(['komponen_id' => 'Komponen praktik tidak aktif atau bukan milik unit ini.']);
        }

        // Dihitung langsung dari majelis final/lembar terkunci, jadi tidak perlu disinkron ke rapor lebih dulu.
        $mapelKelas = MapelKelas::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->where('mapel_id', $input['mapel_id'])->pluck('id')->all();
        $anggota = KelasSantri::query()->where('kelas_id', $kelas->id)->pluck('santri_id')->all();
        $sumber = collect(GabunganNilai::hitung($event))->whereIn('mapel_kelas_id', $mapelKelas)->flatMap(fn (array $m): array => $m['baris'])
            ->filter(fn (array $b): bool => $b['gabungan'] !== null && in_array($b['santri_id'], $anggota, true));

        if ($sumber->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Event ini belum punya nilai final untuk mapel dan rombel tersebut.']);
        }

        $isi = $dilewati = 0;

        foreach ($sumber as $b) {
            $baris = NilaiUjianPraktik::query()->withoutGlobalScopes()->firstOrNew(['santri_id' => $b['santri_id'], 'komponen_id' => (int) $input['komponen_id'], 'tahun_ajaran_id' => $kelas->tahun_ajaran_id]);

            if ($baris->exists && $baris->sumber === 'manual') {
                $dilewati++;

                continue;
            }

            $baris->fill(['unit_id' => $kelas->unit_id, 'nilai' => $b['gabungan'], 'sumber' => 'event', 'ujian_event_id' => $event->id])->save();
            $isi++;
        }

        return ActionResult::ok(
            data: ['diisi' => $isi, 'dilewati' => $dilewati],
            subject: $kelas,
            before: [],
            after: ['ujian_event_id' => $event->id, 'komponen_id' => (int) $input['komponen_id'], 'mapel_id' => (int) $input['mapel_id'], 'diisi' => $isi, 'dilewati_manual' => $dilewati],
            message: "{$isi} nilai praktik ditarik dari event ujian".($dilewati > 0 ? ", {$dilewati} isian manual dibiarkan." : '.'),
        );
    }
}
