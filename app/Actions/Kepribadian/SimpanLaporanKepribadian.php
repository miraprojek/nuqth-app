<?php

namespace App\Actions\Kepribadian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Models\Kelas;
use App\Models\LaporanKepribadian;
use App\Models\Santri;
use App\Support\Kepribadian\AksesKepribadian;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menulis catatan pembina pada laporan draf (dibuat bila belum ada). Musyrif hanya catatan musyrif kamar binaannya; wali kelas sisanya. R1.
 *
 * Input: kelas_id, semester, santri_id, dan isian yang diubah (`LaporanKepribadian::ISIAN`).
 */
final class SimpanLaporanKepribadian extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan catatan laporan kepribadian';
    }

    public function permission(): string
    {
        return 'kepribadian.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->find(self::id($input, 'kelas_id'));

        if (! parent::authorize($actor, $input) || $kelas === null) {
            return parent::authorize($actor, $input);
        }

        $boleh = AksesKepribadian::isian($actor, $kelas, self::id($input, 'santri_id') ?? 0);

        return $boleh !== [] && array_diff(array_intersect(LaporanKepribadian::ISIAN, array_keys($input)), $boleh) === [];
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            // Panjangnya dibatasi supaya laporan tetap dua halaman.
            'catatan_musyrif' => ['nullable', 'string', 'max:600'],
            'catatan_wali_kelas' => ['nullable', 'string', 'max:600'],
            'catatan_talenta' => ['nullable', 'string', 'max:400'],
            'amanah' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        // Kunci santri supaya dua penyimpan bersamaan tidak membuat dua baris.
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->lockForUpdate()->anggotaRombel([$kelas->id])->find($input['santri_id'])
            ?? throw ValidationException::withMessages(['santri_id' => istilah('santri').' ini bukan anggota kelas '.$kelas->nama.'.']);
        $l = LaporanKepribadian::query()->withoutGlobalScope('unit')->withTrashed()->firstOrNew([
            'unit_id' => $kelas->unit_id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => $input['semester'],
        ]);

        if ($l->exists && ! $l->trashed() && $l->terbit()) {
            throw ValidationException::withMessages(['santri_id' => 'Laporan sudah terbit. Tarik dulu sebelum mengubah catatannya.']);
        }

        if ($l->trashed()) {
            $l->restore();
        }

        $isian = array_map(fn (?string $t): ?string => trim((string) $t) ?: null, Arr::only($input, LaporanKepribadian::ISIAN));
        $lama = $l->only(array_keys($isian));
        $l->fill([...$isian, 'kelas_id' => $kelas->id])->save();

        return ActionResult::ok(data: ['laporan_id' => $l->id], subject: $l, before: $lama, after: $isian, message: "Catatan {$santri->nama} tersimpan.");
    }
}
