<?php

namespace App\Actions\Transkrip;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\NilaiUjianSekolah;
use App\Models\UjianEvent;
use App\Models\UjianNilaiGabungan;
use App\Queries\Transkrip\NilaiKelasAkhir;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Mengisi awal Nilai Ujian Sekolah atau Niha'i satu rombel dari nilai gabungan event ujian (Tahap 12D-2, D-186). Isian manual TU/panitia tidak ditimpa. R1. */
final class TarikNilaiUjianSekolah extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tarik nilai ujian sekolah / niha\'i dari event ujian';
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
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->where(NilaiKelasAkhir::rombel(...))->whereNull('deleted_at')],
            'ujian_event_id' => ['required', 'integer', Rule::exists('ujian_event', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        $anggota = KelasSantri::query()->where('kelas_id', $kelas->id)->pluck('santri_id')->all();
        $sumber = UjianNilaiGabungan::query()->with('mapelKelas')->where('ujian_event_id', $input['ujian_event_id'])->whereIn('santri_id', $anggota === [] ? [0] : $anggota)
            ->get()->filter(fn (UjianNilaiGabungan $n): bool => $n->mapelKelas->kelas_id === $kelas->id);

        if ($sumber->isEmpty()) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Event ini belum punya nilai gabungan untuk rombel tersebut. Sinkronkan nilai ujian lebih dulu.']);
        }

        $isi = $dilewati = 0;

        foreach ($sumber as $n) {
            $baris = NilaiUjianSekolah::query()->withoutGlobalScopes()->firstOrNew(['santri_id' => $n->santri_id, 'mapel_id' => $n->mapelKelas->mapel_id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'jalur' => $kelas->tipe_rombel->value]);

            if ($baris->exists && $baris->sumber === 'manual') {
                $dilewati++;

                continue;
            }

            $baris->fill(['unit_id' => $kelas->unit_id, 'nilai' => $n->gabungan, 'sumber' => 'event', 'ujian_event_id' => $n->ujian_event_id])->save();
            $isi++;
        }

        return ActionResult::ok(
            data: ['diisi' => $isi, 'dilewati' => $dilewati],
            subject: $kelas,
            before: [],
            after: ['ujian_event_id' => (int) $input['ujian_event_id'], 'diisi' => $isi, 'dilewati_manual' => $dilewati],
            message: "{$isi} nilai ditarik dari event ujian".($dilewati > 0 ? ", {$dilewati} isian manual dibiarkan." : '.'),
        );
    }
}
