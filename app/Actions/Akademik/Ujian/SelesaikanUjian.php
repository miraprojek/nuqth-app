<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use App\Support\Akademik\PenilaiPeserta;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Menyelesaikan pengerjaan CBT (oleh peserta, atau otomatis saat waktu habis) lalu menilai otomatis.
 * Esai menunggu koreksi ustadz (perlu_koreksi). R1.
 */
final class SelesaikanUjian extends Action
{
    use KonteksPeserta;

    public function __construct(private readonly PenilaiPeserta $penilai) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Selesaikan ujian';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPeserta($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'peserta_id' => ['required', 'integer', Rule::exists('ujian_peserta', 'id')->whereNull('urutan_soal_json')],
            'sesi_id' => ['sometimes', 'string', 'max:100'],
            'alasan' => ['sometimes', Rule::in(['selesai', 'waktu_habis', 'ditutup'])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = $this->pesertaAktif($actor, $input, izinkanJeda: $actor->isSystem());
        $alasan = $input['alasan'] ?? ($peserta->sisaDetik() === 0 ? 'waktu_habis' : 'selesai');

        $peserta->fill(['status' => StatusPeserta::Selesai, 'selesai_pada' => now(), 'sesi_id' => null])->save();
        $this->penilai->hitung($peserta);
        UjianKejadian::query()->create(['ujian_peserta_id' => $peserta->id, 'jenis' => $alasan === 'selesai' ? 'selesai' : 'waktu_habis', 'pada' => now()]);

        return ActionResult::ok(
            data: ['nilai' => $peserta->nilai === null ? null : (float) $peserta->nilai, 'perlu_koreksi' => $peserta->perlu_koreksi],
            subject: $peserta,
            before: ['status' => StatusPeserta::Mengerjakan->value],
            after: ['status' => StatusPeserta::Selesai->value, 'alasan' => $alasan, 'skor' => (float) $peserta->skor, 'nilai' => $peserta->nilai === null ? null : (float) $peserta->nilai],
            message: 'Jawaban sudah dikumpulkan.',
        );
    }

    /**
     * Untuk penyapuan otomatis: peserta yang batas waktunya lewat.
     *
     * @return Collection<int, int>
     */
    public static function kedaluwarsa(): Collection
    {
        return UjianPeserta::query()
            ->where('status', StatusPeserta::Mengerjakan->value)
            ->whereNull('urutan_soal_json') // mesin CBT baru punya penyapu sendiri
            ->where('batas_pada', '<', now()->subSeconds(SimpanJawaban::TOLERANSI))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);
    }
}
