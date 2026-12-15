<?php

namespace App\Jobs;

use App\Actions\Akademik\Rapor\ProsesCetakRapor;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Antrean cetak PDF rapor satu kelas (SPEC §6.3, target < 60 detik / 30 santri). Logika di Action. */
final class CetakRaporKelasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $raporCetakId) {}

    public function handle(ActionRunner $runner): void
    {
        $runner->run(app(ProsesCetakRapor::class), Actor::system(), ['rapor_cetak_id' => $this->raporCetakId]);
    }
}
