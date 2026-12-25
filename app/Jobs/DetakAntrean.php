<?php

namespace App\Jobs;

use App\Support\Sistem\Detak;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Membuktikan pekerja antrean hidup. Unik supaya tidak menumpuk saat pekerja mati. */
final class DetakAntrean implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(): void
    {
        Detak::catat(Detak::ANTREAN);
    }
}
