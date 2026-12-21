<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/** Menampilkan atau menyembunyikan nilai CBT untuk santri. Yang esainya belum selesai dikoreksi tetap melihat "menunggu". R2. */
final class PublikasikanNilai extends Action
{
    use KelolaJadwal;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Publikasikan nilai CBT';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehJadwal($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()], 'tampil' => ['required', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ujian = self::jadwalTerkunci((int) $input['ujian_id']);
        $lama = $ujian->tampilkan_nilai;
        $ujian->fill(['tampilkan_nilai' => (bool) $input['tampil']])->save();
        $tunggu = $ujian->tampilkan_nilai ? $ujian->peserta()->where('perlu_koreksi', true)->count() : 0;

        return ActionResult::ok(
            subject: $ujian,
            before: ['tampilkan_nilai' => $lama],
            after: ['tampilkan_nilai' => $ujian->tampilkan_nilai],
            warnings: $tunggu > 0 ? ["{$tunggu} peserta masih menunggu koreksi uraian; nilainya belum tampil."] : [],
            message: $ujian->tampilkan_nilai ? 'Nilai sekarang terlihat oleh peserta.' : 'Nilai disembunyikan dari peserta.',
        );
    }
}
