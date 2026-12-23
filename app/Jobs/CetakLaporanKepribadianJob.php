<?php

namespace App\Jobs;

use App\Actions\Kepribadian\ProsesCetakKepribadian;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Antrean cetak Laporan Kepribadian satu kelas (Tahap 12E-3). Logika di Action. */
final class CetakLaporanKepribadianJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(public readonly int $cetakId) {}

    public function handle(ActionRunner $runner): void
    {
        $runner->run(app(ProsesCetakKepribadian::class), Actor::system(), ['cetak_id' => $this->cetakId]);
    }
}
