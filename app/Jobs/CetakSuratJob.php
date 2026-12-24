<?php

namespace App\Jobs;

use App\Actions\Surat\ProsesCetakSurat;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Antrean cetak massal surat resmi (Tahap 12G-2). Logika di Action. */
final class CetakSuratJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $cetakId) {}

    public function handle(ActionRunner $runner): void
    {
        $runner->run(app(ProsesCetakSurat::class), Actor::system(), ['cetak_id' => $this->cetakId]);
    }
}
