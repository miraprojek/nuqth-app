<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLayanan;
use App\Models\PenugasanPengurus;
use App\Models\SuratKeluar;
use App\Support\Surat\AksesSurat;

/** Cabut surat sah; QR-nya langsung berstatus dicabut. Mencabut SK ikut mencabut SPA-nya (D-226). R2. Input: surat_keluar_id, alasan */
final class CabutSurat extends Action
{
    use MengelolaSuratResmi;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Cabut surat resmi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return $s === null || AksesSurat::putuskan($actor, $s->unit_id, 'surat_resmi.cabut');
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => self::aturanId(), 'alasan' => ['required', 'string', 'min:10', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = self::kunci((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Disahkan) {
            return ActionResult::rejected('Hanya surat yang sah yang bisa dicabut.');
        }

        $turunan = SuratKeluar::query()->withoutGlobalScope('unit')->where('induk_id', $s->id)->whereIn('status', [StatusLayanan::Draf->value, StatusLayanan::Diajukan->value, StatusLayanan::Disahkan->value])
            ->orderBy('id')->lockForUpdate()->get();

        if ($turunan->contains(fn (SuratKeluar $t): bool => $t->jenis_surat === JenisSurat::SkPengurus && $t->status === StatusLayanan::Disahkan)) {
            return ActionResult::rejected('SK ini punya SK susulan yang masih sah. Cabut SK susulannya lebih dulu.');
        }

        $this->cabut($s, $input['alasan'], $actor->userId);
        $spa = 0;

        foreach ($turunan as $t) {
            if ($t->status === StatusLayanan::Disahkan) {
                $this->cabut($t, mb_substr("SK {$s->nomor} dicabut: {$input['alasan']}", 0, 255), $actor->userId);
                $spa++;
            } else {
                $t->forceFill(['status' => StatusLayanan::Dibatalkan, 'dibatalkan_pada' => now(), 'kunci_spa' => null])->save();
            }
        }

        if ($s->jenis_surat === JenisSurat::SkPengurus) {
            PenugasanPengurus::query()->withoutGlobalScope('unit')->where('masa_khidmat_id', $s->masa_khidmat_id)->where('nomor_sk', $s->nomor)->update(['nomor_sk' => null]);
        }

        return ActionResult::ok(data: ['id' => $s->id, 'spa_dicabut' => $spa], subject: $s, before: ['status' => 'disahkan'], after: ['status' => 'dicabut', 'alasan' => $input['alasan'], 'spa_dicabut' => $spa],
            message: "Surat {$s->nomor} dicabut".($spa > 0 ? " beserta {$spa} SPA." : '.'));
    }

    private function cabut(SuratKeluar $s, string $alasan, ?int $userId): void
    {
        $s->forceFill(['status' => StatusLayanan::Dicabut, 'dibatalkan_pada' => now(), 'alasan_batal' => $alasan, 'kunci_spa' => null])->save();
        self::ubahVerifikasi($s, StatusDokumenVerifikasi::Dicabut, ['dicabut_at' => now(), 'dicabut_oleh' => $userId, 'alasan_cabut' => $alasan]);
    }
}
