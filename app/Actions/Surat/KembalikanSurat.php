<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use App\Support\Surat\AksesSurat;

/** Kembalikan ajuan ke draf dengan catatan. Pengesah atau petugas penerbitnya (menarik ajuan sendiri). R1. Input: surat_keluar_id, catatan */
final class KembalikanSurat extends Action
{
    use MengelolaSuratResmi;

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Kembalikan surat ke draf';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return $s === null || AksesSurat::putuskan($actor, $s->unit_id) || AksesSurat::kelola($actor, $s->unit_id);
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => self::aturanId(), 'catatan' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = self::kunci((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Diajukan) {
            return ActionResult::rejected('Surat ini tidak sedang diajukan.');
        }

        $s->forceFill(['status' => StatusLayanan::Draf, 'catatan' => $input['catatan'], 'sidik_ajuan' => null])->save();
        $pengaju = User::query()->find($s->diajukan_oleh);

        if ($pengaju !== null && $pengaju->id !== $actor->userId) {
            $this->notifikasi->kirim('persetujuan_internal', [Penerima::user($pengaju)], ['jenis' => 'surat dikembalikan', 'judul' => "{$s->jenis_surat->getLabel()} — {$input['catatan']}"], ['kanal' => ['inapp', 'push'], 'subjek' => 'Surat dikembalikan']);
        }

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: ['status' => 'diajukan'], after: ['status' => 'draf', 'catatan' => $input['catatan']], message: 'Surat dikembalikan ke draf.');
    }
}
