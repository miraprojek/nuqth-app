<?php

namespace App\Actions\Asrama;

use App\Actions\Action;
use App\Actions\Asrama\Concerns\CakupanAsrama;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSantri;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Menempatkan santri ke kamar (atau mengeluarkan dari asrama bila kamar_id kosong). Penempatan lama
 * ditutup per tanggal mulai; riwayat tetap tersimpan. Cek kapasitas & jenis kelamin gedung. R1.
 *
 * Input: kamar_id?, santri_ids[] (≤ 100), mulai?, catatan?.
 */
final class TempatkanKamar extends Action
{
    use CakupanAsrama;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tempatkan '.mb_strtolower(istilah('santri')).' ke kamar';
    }

    public function permission(): string
    {
        return 'asrama.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input) || ! $this->bolehKelolaKamar($actor, self::id($input, 'kamar_id'))) {
            return false;
        }

        foreach ((array) ($input['santri_ids'] ?? []) as $id) {
            if (is_numeric($id) && ! AksesPembinaan::santri($actor, (int) $id)) {
                return false;
            }
        }

        return true;
    }

    public function rules(array $input): array
    {
        return [
            'kamar_id' => ['nullable', 'integer', 'exists:kamar,id,deleted_at,NULL'],
            'santri_ids' => ['required', 'array', 'min:1', 'max:100'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
            'mulai' => ['nullable', 'date'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ids = array_map('intval', (array) $input['santri_ids']);
        $mulai = Carbon::parse((string) ($input['mulai'] ?? today()->toDateString()))->startOfDay();
        $kamar = isset($input['kamar_id']) ? Kamar::query()->with('gedung')->findOrFail((int) $input['kamar_id']) : null;
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->get()->keyBy('id');

        if ($kamar !== null) {
            if (! $kamar->is_aktif) {
                throw ValidationException::withMessages(['kamar_id' => 'Kamar tidak aktif.']);
            }

            foreach ($santri as $s) {
                if ($s->status !== StatusSantri::Aktif) {
                    throw ValidationException::withMessages(['santri_ids' => "{$s->nama} tidak aktif."]);
                }

                if ($kamar->gedung->jk !== null && $s->jk !== $kamar->gedung->jk) {
                    throw ValidationException::withMessages(['santri_ids' => "{$s->nama} tidak sesuai jenis kelamin gedung {$kamar->gedung->nama}."]);
                }

                if ($kamar->gedung->unit_id !== null && $kamar->gedung->unit_id !== $s->unit_id) {
                    throw ValidationException::withMessages(['santri_ids' => "{$s->nama} bukan dari unit gedung ini."]);
                }
            }

            $sudah = $kamar->penghuniAktif()->pluck('santri_id')->map(fn ($id): int => (int) $id)->all();
            $baru = array_values(array_diff($ids, $sudah));
            $terisi = count($sudah) + count($baru);

            if ($terisi > $kamar->kapasitas) {
                throw ValidationException::withMessages(['santri_ids' => "Kapasitas kamar {$kamar->nama} {$kamar->kapasitas}; akan terisi {$terisi}."]);
            }
        } else {
            $baru = $ids;
        }

        // Tutup penempatan aktif lain (pindah kamar / keluar asrama).
        $ditutup = KamarPenghuni::query()
            ->whereIn('santri_id', $baru)
            ->whereNull('selesai')
            ->when($kamar !== null, fn ($q) => $q->where('kamar_id', '!=', $kamar?->id))
            ->get();

        foreach ($ditutup as $p) {
            $p->update(['selesai' => $mulai->copy()->subDay()->max($p->mulai)]);
        }

        if ($kamar !== null) {
            foreach ($baru as $id) {
                KamarPenghuni::query()->create(['kamar_id' => $kamar->id, 'santri_id' => $id, 'mulai' => $mulai, 'catatan' => ($input['catatan'] ?? null) ?: null]);
            }
        }

        return ActionResult::ok(
            data: ['kamar_id' => $kamar?->id, 'ditempatkan' => $kamar === null ? 0 : count($baru), 'dikeluarkan' => $ditutup->count()],
            subject: $kamar,
            before: ['penempatan_ditutup' => $ditutup->map(fn (KamarPenghuni $p): array => ['santri_id' => $p->santri_id, 'kamar_id' => $p->kamar_id])->values()->all()],
            after: ['kamar_id' => $kamar?->id, 'santri_ids' => $baru, 'mulai' => $mulai->toDateString()],
            message: $kamar === null
                ? "{$ditutup->count()} ".mb_strtolower(istilah('santri')).' dikeluarkan dari asrama.'
                : count($baru).' '.mb_strtolower(istilah('santri'))." ditempatkan di kamar {$kamar->nama}.",
        );
    }
}
