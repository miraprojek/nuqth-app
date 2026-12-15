<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusOutbox;
use App\Jobs\ProsesOutbox;
use App\Models\NotifikasiOutbox;
use Illuminate\Support\Facades\DB;

/** Antrekan ulang pesan yang gagal (percobaan direset). R1. Input: notifikasi_outbox_id */
final class KirimUlangNotifikasi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kirim ulang notifikasi';
    }

    public function permission(): string
    {
        return 'notifikasi.kelola';
    }

    public function rules(array $input): array
    {
        return ['notifikasi_outbox_id' => ['required', 'integer', 'exists:notifications_outbox,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $baris = NotifikasiOutbox::query()->lockForUpdate()->findOrFail((int) $input['notifikasi_outbox_id']);

        if ($baris->status !== StatusOutbox::Gagal) {
            return ActionResult::rejected('Hanya pesan berstatus gagal yang bisa dikirim ulang.');
        }

        $baris->forceFill(['status' => StatusOutbox::Menunggu, 'percobaan' => 0, 'jadwal_kirim' => now(), 'error' => null])->save();
        DB::afterCommit(fn () => ProsesOutbox::dispatch());

        return ActionResult::ok(data: ['id' => $baris->id], subject: $baris, before: ['status' => 'gagal'], after: ['status' => 'menunggu'],
            message: 'Pesan diantrekan ulang.');
    }
}
