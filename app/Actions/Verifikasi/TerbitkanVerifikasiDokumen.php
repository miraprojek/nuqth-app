<?php

namespace App\Actions\Verifikasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\TipeRombel;
use App\Support\AksesUnit;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;

/**
 * Terbitkan kode QR verifikasi untuk satu dokumen (Tahap 12D-1, D-164). R1, idempoten: isi sama → kode lama.
 * Action cetak (rapor, KHS, analitik) memanggil {@see VerifikasiDokumenService::terbitkan()} langsung di dalam transaksinya sendiri.
 */
final class TerbitkanVerifikasiDokumen extends Action
{
    public function __construct(private readonly VerifikasiDokumenService $layanan) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Terbitkan kode verifikasi dokumen';
    }

    public function permission(): string
    {
        return 'rapor.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isSystem()) {
            return true;
        }

        $jenis = JenisDokumenVerifikasi::tryFrom((string) ($input['jenis'] ?? ''));
        $unit = self::id($input, 'unit_id');

        return $jenis !== null && $actor->can($jenis->izinTerbit())
            && ($unit === null || AksesUnit::boleh($actor, $unit));
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::enum(JenisDokumenVerifikasi::class)],
            'jalur' => ['nullable', Rule::enum(TipeRombel::class)],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'subjek_type' => ['required', Rule::in(VerifikasiDokumenService::SUBJEK)],
            'subjek_id' => ['required', 'integer', 'min:1'],
            'periode_label' => ['required', 'string', 'max:80'],
            'tahun_semester' => ['required', 'regex:/^\d{4}-[12]$/'],
            'nomor_dokumen' => ['nullable', 'string', 'max:80'],
            'final' => ['boolean'],
            'payload' => ['required', 'array'],
            'metadata' => ['array'],
            'metadata.*' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $dok = $this->layanan->terbitkan([
            'jenis' => JenisDokumenVerifikasi::from($input['jenis']),
            'jalur' => isset($input['jalur']) ? TipeRombel::from($input['jalur']) : null,
            'unit_id' => (int) $input['unit_id'],
            'subjek_type' => $input['subjek_type'],
            'subjek_id' => (int) $input['subjek_id'],
            'periode_label' => $input['periode_label'],
            'tahun_semester' => $input['tahun_semester'],
            'nomor_dokumen' => $input['nomor_dokumen'] ?? null,
            'final' => (bool) ($input['final'] ?? false),
            'payload' => $input['payload'],
            'metadata' => $input['metadata'] ?? [],
        ], $actor->userId);

        $baru = $dok->wasRecentlyCreated;

        return ActionResult::ok(
            data: ['kode' => $dok->kode, 'url' => $dok->url(), 'baru' => $baru],
            subject: $baru ? $dok : null,
            before: $baru ? null : [],
            after: $baru ? ['kode' => $dok->kode, 'jenis' => $dok->jenis_dokumen->value, 'periode' => $dok->periode_label] : [],
            message: $baru ? "Kode verifikasi {$dok->kode} diterbitkan." : 'Kode verifikasi masih berlaku (isi dokumen tidak berubah).',
        );
    }
}
