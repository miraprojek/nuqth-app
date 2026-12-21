<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\UjianPeserta;
use App\Support\Cbt\PenilaiSesi;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Mengumpulkan jawaban CBT (oleh peserta, atau sistem saat waktu habis) lalu menilai soal objektif dan memberi saran
 * skor kata kunci untuk esai. Aman dipanggil berulang. R1.
 */
final class KumpulkanUjian extends Action
{
    use SesiPeserta;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kumpulkan ujian CBT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPeserta($actor, $input);
    }

    public function rules(array $input): array
    {
        return self::aturanJawaban();
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = self::pesertaTerkunci((int) $input['peserta_id']);
        $sebelum = $peserta->status;

        if (in_array($sebelum, [StatusPeserta::Selesai, StatusPeserta::Dikick], true)) {
            return ActionResult::ok(data: self::keadaan($peserta), message: 'Jawaban sudah dikumpulkan.');
        }

        if ($sebelum === StatusPeserta::Belum || ($sebelum === StatusPeserta::Dikunci && ! $actor->isSystem())) {
            throw ValidationException::withMessages(['peserta_id' => $sebelum === StatusPeserta::Belum ? 'Ujian ini belum dimulai.' : 'Ujian Anda dikunci pengawas. Hubungi pengawas ruang.']);
        }

        self::pastikanPerangkat($actor, $peserta, $input);
        self::simpanJawaban($peserta, $input);
        PenilaiSesi::tutup($peserta, $peserta->sisaDetik() === 0 ? 'waktu_habis' : 'selesai');

        return ActionResult::ok(
            data: self::keadaan($peserta),
            subject: $peserta,
            before: ['status' => $sebelum->value],
            after: ['status' => $peserta->status->value, 'nilai' => $peserta->nilai, 'perlu_koreksi' => $peserta->perlu_koreksi],
            message: 'Jawaban sudah dikumpulkan.',
        );
    }

    /**
     * Sesi yang lewat deadline + masa tenggang, untuk penyapu 5 menit.
     *
     * @return Collection<int, int>
     */
    public static function kedaluwarsa(): Collection
    {
        return UjianPeserta::query()->where('status', StatusPeserta::Mengerjakan->value)->whereNotNull('urutan_soal_json')
            ->where('batas_pada', '<', now()->subSeconds(self::TENGGANG))->pluck('id')->map(fn (mixed $id): int => (int) $id);
    }
}
