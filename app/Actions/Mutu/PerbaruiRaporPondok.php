<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\RaporPondokSnapshot;
use App\Mutu\HasilIndikator;
use App\Mutu\KonteksRapor;
use App\Mutu\RaporPondok;

/**
 * Hitung ulang Rapor Pondok untuk cakupan unit Actor, timpa cache-nya, dan simpan snapshot harian (tren Evaluasi Mudir).
 * R1. Tanpa input.
 */
final class PerbaruiRaporPondok extends Action
{
    public function __construct(private readonly RaporPondok $rapor) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Perbarui Rapor Pondok';
    }

    public function permission(): string
    {
        return 'mutu.view';
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $konteks = KonteksRapor::untuk($actor);
        $hasil = $this->rapor->perbarui($konteks);

        $snapshot = RaporPondokSnapshot::query()->updateOrCreate(
            ['tanggal' => $konteks->tanggal->toDateString(), 'cakupan' => $konteks->cakupan()],
            [
                'skor' => $hasil->skor,
                'bidang_cukup' => $hasil->bidangCukup,
                'rincian' => collect($hasil->indikator)->mapWithKeys(fn (HasilIndikator $i): array => [$i->key => ['skor' => $i->skor, 'cukup' => $i->cukup]])->all(),
            ],
        );

        return ActionResult::ok(
            data: ['skor' => $hasil->skor, 'bidang_cukup' => $hasil->bidangCukup, 'cakupan' => $konteks->cakupan()],
            subject: $snapshot,
            after: ['skor' => $hasil->skor, 'bidang_cukup' => $hasil->bidangCukup],
            message: $hasil->skor === null
                ? 'Rapor Pondok diperbarui. Skor total tampil setelah minimal '.RaporPondok::MIN_BIDANG.' bidang memenuhi syarat data.'
                : "Rapor Pondok diperbarui: skor {$hasil->skor}.",
        );
    }
}
