<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKonseling;
use App\Models\KasusBk;
use App\Models\Konseling;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat sesi konseling individu/kelompok (SPEC §6.7). Catatan & tindak lanjut dienkripsi; hanya
 * konselor & mudir yang boleh menulis/membuka (D-068). R3: agent selalu ditolak. Audit hanya menyimpan
 * metadata — kunci input `catatan_rahasia`/`tindak_lanjut_rahasia` disembunyikan Masker.
 *
 * Input: jenis, santri_ids[], kasus_bk_id?, waktu, topik, catatan_rahasia, tindak_lanjut_rahasia?.
 */
final class CatatKonseling extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Catat sesi konseling';
    }

    public function permission(): string
    {
        return 'konseling.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! AksesPembinaan::bukaKonseling($actor)) {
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
            'jenis' => ['required', Rule::enum(JenisKonseling::class)],
            'santri_ids' => ['required', 'array', 'min:1', 'max:30'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
            'kasus_bk_id' => ['nullable', 'integer', 'exists:kasus_bk,id,deleted_at,NULL'],
            'waktu' => ['required', 'date', 'before_or_equal:now'],
            'topik' => ['required', 'string', 'max:200'],
            'catatan_rahasia' => ['required', 'string', 'min:5', 'max:10000'],
            'tindak_lanjut_rahasia' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ids = array_map('intval', (array) $input['santri_ids']);
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->get();
        $unit = $santri->pluck('unit_id')->unique();

        if ($input['jenis'] === JenisKonseling::Individu->value && count($ids) !== 1) {
            throw ValidationException::withMessages(['santri_ids' => 'Konseling individu hanya untuk satu '.mb_strtolower(istilah('santri')).'.']);
        }

        if ($unit->count() !== 1) {
            throw ValidationException::withMessages(['santri_ids' => 'Peserta konseling kelompok harus dari unit yang sama.']);
        }

        if (isset($input['kasus_bk_id'])) {
            $kasus = KasusBk::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['kasus_bk_id']);

            if (! in_array($kasus->santri_id, $ids, true)) {
                throw ValidationException::withMessages(['kasus_bk_id' => 'Kasus ini bukan milik peserta konseling.']);
            }
        }

        $konseling = Konseling::query()->create([
            'unit_id' => (int) $unit->first(),
            'jenis' => $input['jenis'],
            'kasus_bk_id' => $input['kasus_bk_id'] ?? null,
            'waktu' => Carbon::parse((string) $input['waktu']),
            'topik' => trim((string) $input['topik']),
            'catatan' => (string) $input['catatan_rahasia'],
            'tindak_lanjut' => ($input['tindak_lanjut_rahasia'] ?? null) ?: null,
            'konselor_id' => $actor->userId,
        ]);
        $konseling->santri()->sync($ids);

        return ActionResult::ok(
            data: ['id' => $konseling->id],
            subject: $konseling,
            before: [],
            after: [...$this->nilaiModel($konseling, ['jenis', 'kasus_bk_id', 'topik']), 'santri_ids' => $ids],
            message: 'Sesi konseling tercatat (catatan terenkripsi).',
        );
    }
}
