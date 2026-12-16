<?php

namespace App\Listeners;

use App\Checkers\PenandaKerja;
use App\Events\ActionBerhasil;

/** Melupakan cache checker yang pemicu()-nya cocok dengan Action yang baru berhasil (SPEC §8.3). */
final class LupakanPenandaKerja
{
    public function __construct(private readonly PenandaKerja $penanda) {}

    public function handle(ActionBerhasil $event): void
    {
        $this->penanda->lupakanUntukAction($event->actionKey);
    }
}
