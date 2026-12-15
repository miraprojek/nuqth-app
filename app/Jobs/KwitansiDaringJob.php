<?php

namespace App\Jobs;

use App\Actions\Keuangan\TerbitkanKwitansiDaring;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Antrean kwitansi PDF + notifikasi pembayaran daring (D-083). Logika di Action. */
final class KwitansiDaringJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $pembayaranId) {}

    public function handle(ActionRunner $runner): void
    {
        $runner->run(app(TerbitkanKwitansiDaring::class), Actor::system(), ['pembayaran_id' => $this->pembayaranId]);
    }
}
