<?php

namespace App\Jobs;

use App\Support\Notifikasi\PengirimOutbox;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Kirim baris outbox yang sudah jatuh tempo (dipicu setelah commit + penjadwal tiap menit). */
final class ProsesOutbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 30;

    public function handle(PengirimOutbox $pengirim): void
    {
        $pengirim->proses();
    }
}
