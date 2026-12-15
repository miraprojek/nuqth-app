<?php

namespace App\Actions\Komunikasi\Bantuan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Tiket;
use App\Models\TiketBalasan;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;

/**
 * Balas tiket: pelapor (tiket miliknya) atau petugas `tiket.tangani`. Balasan petugas boleh internal (catatan,
 * tidak terlihat pelapor). Balasan petugas → status diproses + notifikasi in-app ke pelapor. R1.
 *
 * Input: tiket_id, isi, internal?
 */
final class BalasTiket extends Action
{
    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Balas tiket';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->userId === null) {
            return false;
        }

        $pelapor = Tiket::query()->whereKey(self::id($input, 'tiket_id'))->value('pelapor_id');

        return $actor->can('tiket.tangani') || ($pelapor !== null && (int) $pelapor === $actor->userId);
    }

    public function rules(array $input): array
    {
        return ['tiket_id' => ['required', 'integer', 'exists:tiket,id'], 'isi' => ['required', 'string', 'max:5000'], 'internal' => ['sometimes', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = Tiket::query()->lockForUpdate()->findOrFail((int) $input['tiket_id']);

        if (in_array($t->status, [StatusLayanan::Ditutup], true)) {
            return ActionResult::rejected('Tiket sudah ditutup.');
        }

        $petugas = $actor->can('tiket.tangani') && $t->pelapor_id !== $actor->userId;
        $internal = $petugas && (bool) ($input['internal'] ?? false);
        $b = TiketBalasan::query()->create(['tiket_id' => $t->id, 'user_id' => $actor->userId, 'internal' => $internal, 'isi' => $input['isi']]);
        $sebelum = $t->status->value;

        if ($petugas && ! $internal) {
            $t->forceFill(['status' => StatusLayanan::Diproses, 'ditugaskan_ke' => $t->ditugaskan_ke ?? $actor->userId])->save();
            $pelapor = User::query()->find($t->pelapor_id);

            if ($pelapor !== null) {
                $this->notifikasi->kirim('persetujuan_internal', [Penerima::user($pelapor)],
                    ['jenis' => 'balasan tiket', 'judul' => "{$t->nomor} — {$t->judul}"], ['kanal' => ['inapp', 'push'], 'subjek' => 'Balasan Pusat Bantuan']);
            }
        } elseif (! $petugas && $t->status === StatusLayanan::Selesai) {
            $t->forceFill(['status' => StatusLayanan::Diproses, 'selesai_pada' => null])->save(); // pelapor membuka lagi
        }

        return ActionResult::ok(data: ['id' => $b->id], subject: $t, before: ['status' => $sebelum], after: ['status' => $t->status->value, 'internal' => $internal],
            message: 'Balasan terkirim.');
    }
}
