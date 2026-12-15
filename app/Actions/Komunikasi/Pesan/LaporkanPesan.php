<?php

namespace App\Actions\Komunikasi\Pesan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Pesan;
use App\Models\PesanAnggota;
use App\Models\PesanLaporan;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;

/** Laporkan pesan bermasalah ke moderator (sekali per pelapor per pesan). R1. Input: pesan_id, alasan */
final class LaporkanPesan extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Laporkan pesan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ($actor->can('pesan.kirim') || $actor->can('pesan.grup'));
    }

    public function rules(array $input): array
    {
        return ['pesan_id' => ['required', 'integer', 'exists:pesan,id'], 'alasan' => ['required', 'string', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pesan = Pesan::query()->findOrFail((int) $input['pesan_id']);

        if (! PesanAnggota::query()->where('pesan_thread_id', $pesan->pesan_thread_id)->where('user_id', $actor->userId)->exists()) {
            return ActionResult::rejected('Anda bukan anggota percakapan ini.');
        }

        $l = PesanLaporan::query()->firstOrCreate(['pesan_id' => $pesan->id, 'pelapor_id' => $actor->userId],
            ['alasan' => $input['alasan'], 'status' => StatusLayanan::Baru]);

        if ($l->wasRecentlyCreated) {
            $this->notifikasi->kirim('persetujuan_internal', Penerima::pemegangIzin('pesan.moderasi'),
                ['jenis' => 'moderasi pesan', 'judul' => 'Laporan pesan: '.mb_substr((string) $input['alasan'], 0, 80)], ['kanal' => ['inapp'], 'kunci' => "lapor-pesan:{$l->id}"]);
        }

        return ActionResult::ok(data: ['id' => $l->id], subject: $l, before: [], after: ['pesan_id' => $pesan->id], message: 'Laporan dikirim ke moderator.');
    }
}
