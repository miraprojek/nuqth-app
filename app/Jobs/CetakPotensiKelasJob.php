<?php

namespace App\Jobs;

use App\Actions\Potensi\Cetak\ProsesCetakPotensi;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Antrean cetak laporan KM satu rombel (Tahap 12E-1). Logika di Action. */
final class CetakPotensiKelasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $potensiCetakId) {}

    public function handle(ActionRunner $runner): void
    {
        $runner->run(app(ProsesCetakPotensi::class), Actor::system(), ['potensi_cetak_id' => $this->potensiCetakId]);
    }
}
