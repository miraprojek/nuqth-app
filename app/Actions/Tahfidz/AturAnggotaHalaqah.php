<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Models\Halaqah;
use App\Models\HalaqahAnggota;
use App\Models\Santri;
use Illuminate\Validation\ValidationException;

/**
 * Menetapkan anggota aktif halaqah (daftar lengkap). Santri yang masih aktif di halaqah lain sejenis
 * dipindahkan; yang tidak lagi ada di daftar diakhiri keanggotaannya (riwayat tetap ada). R1.
 *
 * Input: halaqah_id, santri_ids[] (boleh kosong untuk mengosongkan).
 */
final class AturAnggotaHalaqah extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur anggota halaqah';
    }

    public function permission(): string
    {
        return 'tahfidz.halaqah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Halaqah::class, self::id($input, 'halaqah_id'));
    }

    public function rules(array $input): array
    {
        return [
            'halaqah_id' => ['required', 'integer', 'exists:halaqah,id,deleted_at,NULL'],
            'santri_ids' => ['present', 'array', 'max:60'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $halaqah = Halaqah::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['halaqah_id']);
        $ids = array_map('intval', (array) $input['santri_ids']);

        if (count($ids) > $halaqah->kapasitas) {
            throw ValidationException::withMessages(['santri_ids' => "Kapasitas halaqah {$halaqah->kapasitas}; dipilih ".count($ids).'.']);
        }

        $salah = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)
            ->where(fn ($q) => $q->where('unit_id', '!=', $halaqah->unit_id)->orWhere('status', '!=', StatusSantri::Aktif->value))
            ->pluck('nama');

        if ($salah->isNotEmpty()) {
            throw ValidationException::withMessages(['santri_ids' => 'Bukan '.mb_strtolower(istilah('santri')).' aktif unit halaqah ini: '.$salah->implode(', ').'.']);
        }

        $kemarin = today()->subDay();
        $sekarang = $halaqah->anggotaAktif()->pluck('santri_id')->map(fn ($id): int => (int) $id)->all();
        $keluar = array_values(array_diff($sekarang, $ids));
        $masuk = array_values(array_diff($ids, $sekarang));

        HalaqahAnggota::query()->where('halaqah_id', $halaqah->id)->whereIn('santri_id', $keluar)->whereNull('selesai')
            ->update(['selesai' => $kemarin, 'updated_by' => $actor->userId]);

        // Satu santri hanya di satu halaqah aktif per jenis: pindahkan dari halaqah lain.
        $pindah = HalaqahAnggota::query()->whereIn('santri_id', $masuk)->whereNull('selesai')
            ->where('jenis', $halaqah->jenis->value)->where('halaqah_id', '!=', $halaqah->id)->count();
        HalaqahAnggota::query()->whereIn('santri_id', $masuk)->whereNull('selesai')
            ->where('jenis', $halaqah->jenis->value)->where('halaqah_id', '!=', $halaqah->id)
            ->update(['selesai' => $kemarin, 'updated_by' => $actor->userId]);

        foreach ($masuk as $id) {
            HalaqahAnggota::query()->create(['halaqah_id' => $halaqah->id, 'santri_id' => $id, 'jenis' => $halaqah->jenis, 'mulai' => today()]);
        }

        return ActionResult::ok(
            data: ['halaqah_id' => $halaqah->id, 'masuk' => count($masuk), 'keluar' => count($keluar), 'pindah' => $pindah],
            subject: $halaqah,
            before: ['santri_ids' => $sekarang],
            after: ['santri_ids' => $ids],
            warnings: $pindah > 0 ? ["{$pindah} ".mb_strtolower(istilah('santri')).' dipindahkan dari halaqah lain.'] : [],
            message: "Anggota halaqah {$halaqah->nama}: ".count($ids).'.',
        );
    }
}
