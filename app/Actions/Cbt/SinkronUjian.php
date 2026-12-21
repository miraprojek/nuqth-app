<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Support\Cbt\PenilaiSesi;

/**
 * Sinkron berkala dari layar ujian: simpan jawaban yang berubah, samakan hitungan pelanggaran, dan kirim balik sisa
 * waktu server. Jawaban setelah deadline + 120 detik diabaikan dan sesi ditutup. Tanpa audit log (seperti
 * SimpanJawaban, D-060): tabel `jawaban` adalah catatannya. R1.
 */
final class SinkronUjian extends Action
{
    use SesiPeserta;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Sinkron jawaban CBT';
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

        // Sesi sudah ditutup: cukup kabarkan statusnya, tanpa menyimpan apa pun.
        if (in_array($peserta->status, [StatusPeserta::Selesai, StatusPeserta::Dikick], true)) {
            return ActionResult::ok(data: self::keadaan($peserta));
        }

        self::pastikanPerangkat($actor, $peserta, $input);
        self::simpanJawaban($peserta, $input);

        if ($peserta->status === StatusPeserta::Mengerjakan) {
            $peserta->fill(['pelanggaran' => self::hitunganTerbesar($peserta, $input, $peserta->pelanggaran)])->save();

            if (self::lewatTenggang($peserta) || $peserta->pelanggaran > $peserta->ujian->max_pelanggaran) {
                PenilaiSesi::tutup($peserta, 'waktu_habis');

                return ActionResult::ok(data: self::keadaan($peserta), subject: $peserta, before: ['status' => StatusPeserta::Mengerjakan->value], after: ['status' => $peserta->status->value]);
            }
        }

        return ActionResult::ok(data: self::keadaan($peserta));
    }
}
