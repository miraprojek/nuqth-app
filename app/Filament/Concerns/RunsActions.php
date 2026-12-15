<?php

namespace App\Filament\Concerns;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Filament\Support\Aksi;

/**
 * Halaman Filament tidak berisi logika bisnis: semua penulisan lewat ActionRunner (SPEC §2 prinsip 1).
 */
trait RunsActions
{
    protected function webActor(): Actor
    {
        return Aksi::actor();
    }

    /**
     * Jalankan Action atas nama user yang sedang login.
     *
     * @param  array<string, mixed>  $input
     * @param  string  $inputPrefix  awalan kunci error dari Action yang dipetakan ke $statePrefix
     * @param  string  $statePrefix  statePath form Filament
     * @param  bool  $dryRun  jalankan lalu batalkan ("Periksa dulu"/pratinjau, D-010)
     */
    protected function runAction(Action $action, array $input, string $inputPrefix = '', string $statePrefix = 'data', bool $dryRun = false): ActionResult
    {
        return Aksi::jalankan($action, $input, $inputPrefix, $statePrefix, $dryRun);
    }
}
