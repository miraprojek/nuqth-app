<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KategoriKasus;
use App\Enums\StatusKasus;
use App\Models\KasusBk;
use App\Models\Santri;
use App\Support\Pembinaan\AksesPembinaan;
use Illuminate\Validation\Rule;

/**
 * Membuka kasus BK (SPEC §6.7 rekap kasus & rujukan). Ringkasan bersifat umum; isi sesi konseling
 * dicatat terpisah dan terenkripsi. R1.
 *
 * Input: santri_id, judul, kategori, ringkasan?, sumber?, sumber_id?, penanggung_jawab_id?.
 */
final class BukaKasusBk extends Action
{
    use MengubahModel;

    public const SUMBER = ['manual', 'pelanggaran', 'kejadian_asrama', 'laporan_perundungan', 'keamanan_kelas', 'uks'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buka kasus BK';
    }

    public function permission(): string
    {
        return 'bk.kasus';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesPembinaan::santri($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'judul' => ['required', 'string', 'max:200'],
            'kategori' => ['required', Rule::enum(KategoriKasus::class)],
            'ringkasan' => ['nullable', 'string', 'max:2000'],
            'sumber' => ['nullable', Rule::in(self::SUMBER)],
            'sumber_id' => ['nullable', 'integer'],
            'penanggung_jawab_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);

        $kasus = KasusBk::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'judul' => trim((string) $input['judul']),
            'kategori' => $input['kategori'],
            'status' => StatusKasus::Terbuka,
            'tanggal_buka' => today(),
            'ringkasan' => ($input['ringkasan'] ?? null) ?: null,
            'sumber' => $input['sumber'] ?? 'manual',
            'sumber_id' => $input['sumber_id'] ?? null,
            'penanggung_jawab_id' => $input['penanggung_jawab_id'] ?? $actor->userId,
        ]);

        return ActionResult::ok(
            data: ['id' => $kasus->id],
            subject: $kasus,
            before: [],
            after: $this->nilaiModel($kasus, ['santri_id', 'judul', 'kategori', 'status', 'sumber', 'sumber_id']),
            message: "Kasus BK untuk {$santri->nama} dibuka.",
        );
    }
}
