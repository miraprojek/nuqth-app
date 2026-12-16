<?php

namespace App\Events;

use App\Agent\Actor;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dikirim ActionRunner setelah Action penulis berhasil dan transaksinya selesai (tidak untuk dry_run/antrean
 * persetujuan). Dipakai untuk melupakan cache turunan: penanda kerja (D-104) dan ringkasan dasbor.
 */
final class ActionBerhasil
{
    use Dispatchable;

    public function __construct(
        public readonly string $actionKey,
        public readonly Actor $actor,
    ) {}
}
