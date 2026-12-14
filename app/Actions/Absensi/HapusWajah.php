<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\CakupanOrang;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisOrang;
use App\Models\FaceEmbedding;
use App\Models\Santri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Hapus data wajah seseorang — PERMANEN (UU PDP, D-041). Riwayat absen & audit tetap ada. R2.
 *
 * Input: person_type, person_id, alasan?.
 */
final class HapusWajah extends Action
{
    use CakupanOrang;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus data wajah';
    }

    public function permission(): string
    {
        return 'absensi_wajah.daftar';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOrang($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'person_type' => ['required', Rule::enum(JenisOrang::class)],
            'person_id' => ['required', 'integer'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = JenisOrang::from((string) $input['person_type']);
        $orang = $jenis->cari((int) $input['person_id']) ?? throw ValidationException::withMessages(['person_id' => $jenis->getLabel().' tidak ditemukan.']);
        $nama = $orang instanceof Santri ? $orang->nama : $orang->nama();
        $jumlah = FaceEmbedding::query()->where('person_type', $jenis->value)->where('person_id', $orang->id)->delete();

        if ($jumlah === 0) {
            return ActionResult::ok(data: ['dihapus' => 0], before: [], after: [], warnings: ["{$nama} belum punya data wajah."], message: 'Tidak ada data wajah.');
        }

        return ActionResult::ok(
            data: ['dihapus' => $jumlah],
            subject: $orang,
            before: ['jumlah_sampel_wajah' => $jumlah],
            after: array_filter(['jumlah_sampel_wajah' => 0, 'alasan' => $input['alasan'] ?? null], fn (mixed $v): bool => $v !== null),
            message: "Data wajah {$nama} dihapus permanen.",
        );
    }
}
