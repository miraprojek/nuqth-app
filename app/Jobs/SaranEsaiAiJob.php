<?php

namespace App\Jobs;

use App\Actions\Cbt\BuatSaranAi;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Saran skor AI untuk satu jawaban esai, atas nama guru yang meminta. Logika di Action. */
final class SaranEsaiAiJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 90;

    public int $tries = 5;

    public function __construct(public readonly int $jawabanId, public readonly int $userId) {}

    public function handle(ActionRunner $runner): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        try {
            $hasil = $runner->run(app(BuatSaranAi::class), Actor::fromUser($user), ['jawaban_id' => $this->jawabanId]);
        } catch (AuthorizationException) {
            return; // akses guru dicabut setelah permintaan
        }

        // Batas per menit atau semua penyedia sedang istirahat: coba lagi nanti.
        if (in_array($hasil->data['status'] ?? null, ['batas_laju', 'luring'], true)) {
            $this->release(90);
        }
    }
}
