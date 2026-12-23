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
use App\Queries\Transkrip\NilaiKelasAkhir;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Isi nilai ujian akhir satu mapel untuk satu rombel: Ujian Sekolah (formal) atau Niha'i (pondok tingkat 6, D-186). Kosong = tidak diujikan. R1. */
final class SimpanNilaiUjianSekolah extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan nilai ujian sekolah / niha\'i';
    }

    public function permission(): string
    {
        return 'transkrip.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->where(NilaiKelasAkhir::rombel(...))->whereNull('deleted_at')],
            'mapel_id' => ['required', 'integer', Rule::exists('mapel_kelas', 'mapel_id')->where('kelas_id', self::id($input, 'kelas_id'))],
            'nilai' => ['required', 'array', 'min:1', 'max:200'],
            'nilai.*.santri_id' => ['required', 'integer', 'distinct'],
            'nilai.*.nilai' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        $anggota = KelasSantri::query()->where('kelas_id', $kelas->id)->pluck('santri_id')->all();

        if (array_diff(array_column($input['nilai'], 'santri_id'), $anggota) !== []) {
            throw ValidationException::withMessages(['nilai' => 'Ada '.istilah('santri').' yang bukan anggota rombel ini.']);
        }

        $ada = NilaiUjianSekolah::query()->withoutGlobalScopes()->where('jalur', $kelas->tipe_rombel->value)->where('mapel_id', $input['mapel_id'])->where('tahun_ajaran_id', $kelas->tahun_ajaran_id)
            ->whereIn('santri_id', $anggota === [] ? [0] : $anggota)->get()->keyBy('santri_id');
        $before = $after = [];

        foreach ($input['nilai'] as $b) {
            $baru = isset($b['nilai']) ? number_format((float) $b['nilai'], 2, '.', '') : null;
            $baris = $ada->get((int) $b['santri_id']);

            if ($baris?->nilai === $baru) {
                continue; // termasuk baris kosong yang memang belum ada
            }

            $before[$b['santri_id']] = $baris?->nilai;
            $after[$b['santri_id']] = $baru;
            $baris ??= new NilaiUjianSekolah(['santri_id' => $b['santri_id'], 'unit_id' => $kelas->unit_id, 'jalur' => $kelas->tipe_rombel->value, 'mapel_id' => $input['mapel_id'], 'tahun_ajaran_id' => $kelas->tahun_ajaran_id]);
            $baris->fill(['nilai' => $baru, 'sumber' => 'manual', 'ujian_event_id' => null])->save();
        }

        return ActionResult::ok(
            data: ['diubah' => count($after)],
            subject: $after === [] ? null : $kelas,
            before: $before === [] ? [] : ['mapel_id' => $input['mapel_id'], 'nilai' => $before],
            after: $after === [] ? [] : ['mapel_id' => $input['mapel_id'], 'nilai' => $after],
            message: $after === [] ? 'Tidak ada nilai yang berubah.' : count($after).' nilai ujian tersimpan.',
        );
    }
}
