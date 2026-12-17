<?php

namespace App\Jobs;

use App\Actions\Cms\OlahVarianFoto;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Membuat varian WebP satu foto (galeri|foto|berita) — D-117. Dijalankan sinkron setelah commit dari Action CMS
 * (admin langsung melihat hasilnya tanpa pekerja antrean), dan bisa diantrekan ulang lewat `publik:olah-ulang`.
 */
final class OlahVarianGaleri implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 120;

    public int $tries = 2;

    public function __construct(public readonly string $jenis, public readonly int $id) {}

    public function handle(ActionRunner $runner): void
    {
        $runner->run(app(OlahVarianFoto::class), Actor::system(), ['jenis' => $this->jenis, 'id' => $this->id]);
    }
}
