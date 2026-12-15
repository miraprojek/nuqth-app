<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\SarprasPeminjaman;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Validation\Rule;

/** Setujui/tolak, serahkan, atau terima kembali peminjaman sarpras. R1. Input: sarpras_peminjaman_id, aksi (setujui|tolak|serahkan|kembalikan|batalkan), catatan? */
final class PutuskanPeminjamanSarpras extends Action
{
    private const ALUR = [
        'setujui' => [StatusLayanan::Diajukan, StatusLayanan::Disetujui],
        'tolak' => [StatusLayanan::Diajukan, StatusLayanan::Ditolak],
        'serahkan' => [StatusLayanan::Disetujui, StatusLayanan::Dipinjam],
        'kembalikan' => [StatusLayanan::Dipinjam, StatusLayanan::Dikembalikan],
    ];

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Proses peminjaman sarpras';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->can('sarpras.kelola')) {
            return true;
        }

        $peminjam = SarprasPeminjaman::query()->whereKey(self::id($input, 'sarpras_peminjaman_id'))->value('peminjam_id');

        return ($input['aksi'] ?? null) === 'batalkan' && $actor->userId !== null && (int) $peminjam === $actor->userId;
    }

    public function rules(array $input): array
    {
        return [
            'sarpras_peminjaman_id' => ['required', 'integer', 'exists:sarpras_peminjaman,id'],
            'aksi' => ['required', Rule::in(['setujui', 'tolak', 'serahkan', 'kembalikan', 'batalkan'])],
            'catatan' => [Rule::requiredIf(($input['aksi'] ?? null) === 'tolak'), 'nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = SarprasPeminjaman::query()->lockForUpdate()->findOrFail((int) $input['sarpras_peminjaman_id']);
        $sebelum = $p->status;

        if ($input['aksi'] === 'batalkan') {
            if (! in_array($p->status, [StatusLayanan::Diajukan, StatusLayanan::Disetujui], true)) {
                return ActionResult::rejected('Peminjaman tidak dapat dibatalkan pada status ini.');
            }
            $baru = StatusLayanan::Dibatalkan;
        } else {
            [$dari, $baru] = self::ALUR[$input['aksi']];
            if ($p->status !== $dari) {
                return ActionResult::rejected("Aksi tidak sesuai: status saat ini {$p->status->getLabel()}.");
            }
        }

        $p->forceFill(['status' => $baru, 'catatan' => $input['catatan'] ?? $p->catatan]
            + (in_array($input['aksi'], ['setujui', 'tolak'], true) ? ['diputuskan_oleh' => $actor->userId, 'diputuskan_pada' => now()] : [])
            + ($input['aksi'] === 'kembalikan' ? ['dikembalikan_pada' => now()] : []))->save();

        if (in_array($input['aksi'], ['setujui', 'tolak'], true) && ($u = User::query()->find($p->peminjam_id)) !== null) {
            $this->notifikasi->kirim('persetujuan_internal', [Penerima::user($u)], ['jenis' => 'peminjaman sarpras', 'judul' => "{$p->keperluan} — {$baru->getLabel()}"],
                ['kanal' => ['inapp'], 'subjek' => 'Peminjaman '.$baru->getLabel()]);
        }

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: ['status' => $sebelum->value], after: ['status' => $baru->value],
            message: 'Peminjaman: '.$baru->getLabel().'.');
    }
}
