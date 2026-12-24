<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\SuratKeluar;
use App\Models\Unit;
use App\Models\User;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use App\Support\Surat\AksesSurat;

/** Ajukan draf surat resmi untuk disahkan orang lain. Sidik isinya disimpan sebagai pembanding saat pengesahan (D-226). R1. Input: surat_keluar_id */
final class AjukanSurat extends Action
{
    use MengelolaSuratResmi;

    public function __construct(private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan surat resmi';
    }

    public function permission(): string
    {
        return 'surat_resmi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return $actor->userId !== null && parent::authorize($actor, $input) && ($s === null || AksesSurat::kelola($actor, $s->unit_id));
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => self::aturanId()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = self::kunci((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Draf) {
            return ActionResult::rejected('Hanya draf yang bisa diajukan.');
        }

        self::pastikanBisaDisahkan($s);
        $s->forceFill(['status' => StatusLayanan::Diajukan, 'diajukan_oleh' => $actor->userId, 'diajukan_pada' => now(), 'sidik_ajuan' => self::sidik($s), 'catatan' => null])->save();
        // Satu pemberitahuan per penerbit, jenis, dan hari, supaya 30 SPA tidak menjadi 30 pesan.
        $this->notifikasi->kirim('persetujuan_internal', $this->pengesah($s, (int) $actor->userId), ['jenis' => 'pengesahan surat', 'judul' => "{$s->jenis_surat->getLabel()} — {$s->penerbit()}"],
            ['kanal' => ['inapp', 'push'], 'subjek' => 'Surat menunggu pengesahan', 'kunci' => "surat-ajuan:{$s->kunci_penerbit}:{$s->jenis_surat->value}:".now()->toDateString()]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: ['status' => 'draf'], after: ['status' => 'diajukan'], message: 'Surat diajukan untuk disahkan.');
    }

    /** @return list<Penerima> */
    private function pengesah(SuratKeluar $s, int $pengaju): array
    {
        $kepala = $s->unit_id === null ? null : User::query()->find(Unit::query()->withoutGlobalScopes()->whereKey($s->unit_id)->value('kepala_user_id'));

        return collect([...($kepala === null ? [] : [Penerima::user($kepala)]), ...Penerima::pemegangIzin('surat_resmi.sahkan', $s->unit_id)])
            ->reject(fn (Penerima $p): bool => in_array($p->userId, [$pengaju, $s->created_by], true))->unique('userId')->values()->all();
    }
}
