<?php

namespace App\Actions\Komunikasi\Pesan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pesan;
use App\Models\PesanAnggota;
use App\Models\PesanThread;
use Illuminate\Support\Carbon;

/**
 * Kirim pesan ke percakapan yang diikuti. Aturan jam kirim (bawaan 05:00–21:00) berlaku kecuali pemegang
 * `pesan.moderasi`; grup terkunci hanya untuk pengelola. R1. Input: pesan_thread_id, isi
 */
final class KirimPesan extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim pesan';
    }

    public function permission(): string
    {
        return 'pesan.kirim';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ($actor->can('pesan.kirim') || $actor->can('pesan.grup'));
    }

    public function rules(array $input): array
    {
        return ['pesan_thread_id' => ['required', 'integer', 'exists:pesan_thread,id'], 'isi' => ['required', 'string', 'max:2000']];
    }

    /** Di dalam jam kirim? (rentang tidak melewati tengah malam). */
    public static function dalamJamKirim(?Carbon $waktu = null): bool
    {
        $jam = ($waktu ?? now())->format('H:i');

        return $jam >= (string) pengaturan('pesan.jam_kirim_mulai', '05:00') && $jam < (string) pengaturan('pesan.jam_kirim_selesai', '21:00');
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = PesanThread::query()->findOrFail((int) $input['pesan_thread_id']);
        $anggota = PesanAnggota::query()->where('pesan_thread_id', $t->id)->where('user_id', $actor->userId)->first();
        $moderator = $actor->can('pesan.moderasi');

        if ($anggota === null) {
            return ActionResult::rejected('Anda bukan anggota percakapan ini.');
        }

        if ($t->dikunci && $anggota->peran !== 'pengelola' && ! $moderator) {
            return ActionResult::rejected('Grup ini hanya dapat ditulis pengelola.');
        }

        if (! $moderator && ! self::dalamJamKirim()) {
            return ActionResult::rejected('Pesan hanya dapat dikirim pukul '.pengaturan('pesan.jam_kirim_mulai', '05:00').'–'.pengaturan('pesan.jam_kirim_selesai', '21:00').'.');
        }

        $p = Pesan::query()->create(['pesan_thread_id' => $t->id, 'user_id' => $actor->userId, 'isi' => trim((string) $input['isi'])]);
        $t->forceFill(['terakhir_pada' => now()])->save();
        $anggota->forceFill(['terakhir_dibaca' => now()])->save();

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['pesan_thread_id' => $t->id], message: 'Pesan terkirim.');
    }
}
