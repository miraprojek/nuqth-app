<?php

namespace App\Actions\Komunikasi\Pesan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PesanAnggota;
use App\Models\PesanThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Buka (atau lanjutkan) percakapan pribadi 1-1 dengan pengguna aktif lain. R1. Input: user_id */
final class MulaiPercakapan extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Mulai percakapan';
    }

    public function permission(): string
    {
        return 'pesan.kirim';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && parent::authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['user_id' => ['required', 'integer', 'exists:users,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lawan = User::query()->findOrFail((int) $input['user_id']);

        if ($lawan->id === $actor->userId || ! $lawan->isActive()) {
            return ActionResult::rejected('Tujuan percakapan tidak valid.');
        }

        $ada = PesanThread::query()->where('jenis', 'pribadi')
            ->whereHas('anggota', fn (Builder $q) => $q->where('user_id', $actor->userId))
            ->whereHas('anggota', fn (Builder $q) => $q->where('user_id', $lawan->id))->first();

        if ($ada !== null) {
            return ActionResult::ok(data: ['id' => $ada->id], before: [], after: [], message: 'Percakapan dibuka.');
        }

        $t = PesanThread::query()->create(['jenis' => 'pribadi', 'terakhir_pada' => now()]);

        foreach ([(int) $actor->userId, $lawan->id] as $uid) {
            PesanAnggota::query()->create(['pesan_thread_id' => $t->id, 'user_id' => $uid, 'peran' => 'anggota']);
        }

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: [], after: ['jenis' => 'pribadi', 'dengan' => $lawan->id], message: 'Percakapan baru dibuat.');
    }
}
