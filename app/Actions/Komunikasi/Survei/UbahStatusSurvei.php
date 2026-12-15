<?php

namespace App\Actions\Komunikasi\Survei;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Survei;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Validation\Rule;

/** Buka survei (dengan pemberitahuan in-app ke target) atau tutup. R1. Input: survei_id, aksi (buka|tutup) */
final class UbahStatusSurvei extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buka/tutup survei';
    }

    public function permission(): string
    {
        return 'survei.kelola';
    }

    public function rules(array $input): array
    {
        return ['survei_id' => ['required', 'integer', 'exists:survei,id'], 'aksi' => ['required', Rule::in(['buka', 'tutup'])]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = Survei::query()->lockForUpdate()->findOrFail((int) $input['survei_id']);
        $sebelum = $s->status->value;

        if ($input['aksi'] === 'buka') {
            if ($s->status !== StatusLayanan::Draf) {
                return ActionResult::rejected('Hanya survei draf yang dapat dibuka.');
            }

            $s->forceFill(['status' => StatusLayanan::Dibuka, 'mulai' => $s->mulai ?? today()])->save();
            $penerima = User::role((array) ($s->target['peran'] ?? []))->where('status', User::STATUS_AKTIF)->get()
                ->map(fn (User $u): Penerima => Penerima::user($u))->all();
            $this->notifikasi->kirim('pengumuman', $penerima, ['judul' => 'Survei: '.$s->judul, 'isi' => 'Mohon luangkan waktu mengisi survei ini.'],
                ['kanal' => ['inapp'], 'kunci' => "survei:{$s->id}", 'subjek' => 'Survei baru']);
        } else {
            if ($s->status !== StatusLayanan::Dibuka) {
                return ActionResult::rejected('Survei tidak sedang dibuka.');
            }

            $s->forceFill(['status' => StatusLayanan::Ditutup, 'selesai' => $s->selesai ?? today()])->save();
        }

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: ['status' => $sebelum], after: ['status' => $s->status->value],
            message: $input['aksi'] === 'buka' ? 'Survei dibuka.' : 'Survei ditutup.');
    }
}
