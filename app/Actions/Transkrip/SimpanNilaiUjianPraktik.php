<?php

namespace App\Actions\Transkrip;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\NilaiUjianPraktik;
use App\Queries\Transkrip\NilaiKelasAkhir;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Isi nilai Ujian Praktik (santri × komponen) satu rombel pondok kelas akhir (D-187). Kosong = belum diuji. R1. */
final class SimpanNilaiUjianPraktik extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan nilai ujian praktik';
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
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->where(NilaiKelasAkhir::rombelPondok(...))->whereNull('deleted_at')],
            'nilai' => ['required', 'array', 'min:1', 'max:3000'],
            'nilai.*.santri_id' => ['required', 'integer'],
            'nilai.*.komponen_id' => ['required', 'integer'],
            'nilai.*.nilai' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'nilai.*.catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail((int) $input['kelas_id']);
        $anggota = KelasSantri::query()->where('kelas_id', $kelas->id)->pluck('santri_id')->all();

        if (array_diff(array_column($input['nilai'], 'santri_id'), $anggota) !== []) {
            throw ValidationException::withMessages(['nilai' => 'Ada '.istilah('santri').' yang bukan anggota rombel ini.']);
        }

        if (array_diff(array_column($input['nilai'], 'komponen_id'), NilaiKelasAkhir::komponen($kelas->unit_id)->pluck('id')->all()) !== []) {
            throw ValidationException::withMessages(['nilai' => 'Ada komponen praktik yang tidak aktif atau bukan milik unit ini.']);
        }

        $ada = NilaiUjianPraktik::query()->withoutGlobalScopes()->where('tahun_ajaran_id', $kelas->tahun_ajaran_id)->whereIn('santri_id', $anggota)
            ->get()->keyBy(fn (NilaiUjianPraktik $n): string => "{$n->santri_id}-{$n->komponen_id}");
        $before = $after = [];

        foreach ($input['nilai'] as $b) {
            $kunci = "{$b['santri_id']}-{$b['komponen_id']}";
            $baris = $ada->get($kunci);
            $nilai = isset($b['nilai']) ? number_format((float) $b['nilai'], 2, '.', '') : null;
            $catatan = array_key_exists('catatan', $b) ? (trim((string) $b['catatan']) ?: null) : $baris?->catatan;

            if ($baris?->nilai === $nilai && $baris?->catatan === $catatan) {
                continue;
            }

            $before[$kunci] = $baris?->only(['nilai', 'catatan']);
            $after[$kunci] = ['nilai' => $nilai, 'catatan' => $catatan];
            // Hanya nilai yang diketik ulang menjadi "manual"; menambah catatan tidak mengubah asal nilai.
            $asal = $baris !== null && $baris->nilai === $nilai ? [] : ['sumber' => 'manual', 'ujian_event_id' => null];
            $baris ??= new NilaiUjianPraktik(['santri_id' => $b['santri_id'], 'unit_id' => $kelas->unit_id, 'komponen_id' => $b['komponen_id'], 'tahun_ajaran_id' => $kelas->tahun_ajaran_id]);
            $baris->fill(['nilai' => $nilai, 'catatan' => $catatan, ...$asal])->save();
            $ada->put($kunci, $baris);
        }

        return ActionResult::ok(
            data: ['diubah' => count($after)],
            subject: $after === [] ? null : $kelas,
            before: $before,
            after: $after,
            message: $after === [] ? 'Tidak ada nilai yang berubah.' : count($after).' nilai ujian praktik tersimpan.',
        );
    }
}
