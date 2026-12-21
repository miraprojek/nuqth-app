<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\UjianKejadian;
use App\Support\Cbt\PenilaiSesi;
use Illuminate\Validation\Rule;

/**
 * Mencatat peserta meninggalkan layar ujian (TAB, BLUR, FULLSCREEN). Pindah tab memicu TAB dan BLUR hampir bersamaan,
 * jadi kejadian dalam 1 detik dihitung satu. Lewat batas pelanggaran → jawaban dikumpulkan paksa (DIKICK). R1.
 */
final class CatatPelanggaran extends Action
{
    use SesiPeserta;

    public const JENIS = ['tab', 'blur', 'fullscreen'];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat pelanggaran CBT';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehPeserta($actor, $input);
    }

    public function rules(array $input): array
    {
        return [...self::aturanJawaban(), 'jenis' => ['required', Rule::in(self::JENIS)]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $peserta = self::pesertaTerkunci((int) $input['peserta_id']);

        if ($peserta->status !== StatusPeserta::Mengerjakan) {
            return ActionResult::ok(data: self::keadaan($peserta));
        }

        self::pastikanPerangkat($actor, $peserta, $input);
        self::simpanJawaban($peserta, $input);

        $rangkap = UjianKejadian::query()->where('ujian_peserta_id', $peserta->id)->whereIn('jenis', self::JENIS)->where('pada', '>=', now()->subSecond())->exists();

        if (! $rangkap) {
            UjianKejadian::query()->create(['ujian_peserta_id' => $peserta->id, 'jenis' => $input['jenis'], 'pada' => now()]);
        }

        $peserta->fill(['pelanggaran' => self::hitunganTerbesar($peserta, $input, $peserta->pelanggaran + ($rangkap ? 0 : 1))])->save();

        if ($peserta->pelanggaran > $peserta->ujian->max_pelanggaran) {
            PenilaiSesi::tutup($peserta, 'dikick');

            return ActionResult::ok(
                data: self::keadaan($peserta),
                subject: $peserta,
                before: ['status' => StatusPeserta::Mengerjakan->value],
                after: ['status' => $peserta->status->value, 'pelanggaran' => $peserta->pelanggaran],
                message: 'Batas pelanggaran terlampaui. Jawaban dikumpulkan paksa.',
            );
        }

        return ActionResult::ok(data: self::keadaan($peserta));
    }
}
