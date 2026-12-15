<?php

namespace App\Actions\Asrama;

use App\Actions\Action;
use App\Actions\Asrama\Concerns\CakupanAsrama;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKejadianAsrama;
use App\Enums\TingkatPelanggaran;
use App\Models\AsramaGedung;
use App\Models\Kamar;
use App\Models\KejadianAsrama;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mencatat kejadian di asrama (SPEC §6.7, MCP `asrama_catat_kejadian` R1): kesehatan, keamanan,
 * kerusakan, kebersihan, perilaku. Bisa diteruskan ke BK lewat TindakLanjutKejadianAsrama.
 *
 * Input: asrama_gedung_id, kamar_id?, waktu?, jenis, tingkat, judul, uraian, santri_ids?, tindakan?.
 */
final class CatatKejadianAsrama extends Action
{
    use CakupanAsrama, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat kejadian asrama';
    }

    public function permission(): string
    {
        return 'asrama.kejadian';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $gedung = AsramaGedung::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'asrama_gedung_id'));

        if ($gedung !== null && $gedung->unit_id !== null && ! AksesUnit::boleh($actor, $gedung->unit_id)) {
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
            'asrama_gedung_id' => ['required', 'integer', 'exists:asrama_gedung,id,deleted_at,NULL'],
            'kamar_id' => ['nullable', 'integer', 'exists:kamar,id,deleted_at,NULL'],
            'waktu' => ['nullable', 'date', 'before_or_equal:now'],
            'jenis' => ['required', Rule::enum(JenisKejadianAsrama::class)],
            'tingkat' => ['required', Rule::enum(TingkatPelanggaran::class)],
            'judul' => ['required', 'string', 'max:150'],
            'uraian' => ['required', 'string', 'min:5', 'max:3000'],
            'santri_ids' => ['nullable', 'array', 'max:30'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
            'tindakan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (isset($input['kamar_id']) && Kamar::query()->whereKey((int) $input['kamar_id'])->value('asrama_gedung_id') !== (int) $input['asrama_gedung_id']) {
            throw ValidationException::withMessages(['kamar_id' => 'Kamar tidak berada di gedung yang dipilih.']);
        }

        $kejadian = KejadianAsrama::query()->create([
            'asrama_gedung_id' => (int) $input['asrama_gedung_id'],
            'kamar_id' => $input['kamar_id'] ?? null,
            'waktu' => isset($input['waktu']) ? Carbon::parse((string) $input['waktu']) : now(),
            'jenis' => $input['jenis'],
            'tingkat' => $input['tingkat'],
            'judul' => trim((string) $input['judul']),
            'uraian' => trim((string) $input['uraian']),
            'santri_ids' => array_values(array_map('intval', (array) ($input['santri_ids'] ?? []))) ?: null,
            'tindakan' => ($input['tindakan'] ?? null) ?: null,
            'status' => 'terbuka',
            'pelapor_id' => $actor->userId,
        ]);

        return ActionResult::ok(
            data: ['id' => $kejadian->id],
            subject: $kejadian,
            before: [],
            after: $this->nilaiModel($kejadian, ['asrama_gedung_id', 'kamar_id', 'jenis', 'tingkat', 'judul', 'santri_ids', 'status']),
            warnings: $kejadian->tingkat === TingkatPelanggaran::Berat ? ['Kejadian berat: segera teruskan ke BK/pimpinan.'] : [],
            message: "Kejadian \"{$kejadian->judul}\" tercatat.",
        );
    }
}
