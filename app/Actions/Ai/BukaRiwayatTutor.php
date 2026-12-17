<?php

namespace App\Actions\Ai;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\AuditLogger;
use App\Agent\Risk;
use App\Models\AiTutorPesan;
use App\Models\AiTutorSesi;
use App\Support\AksesTutor;

/**
 * Membuka isi percakapan AI Tutor seorang santri (Fase 12, D-131 — pengawasan penuh). R0, tetapi SETIAP pembukaan
 * dicatat ke audit log (`ai_tutor.lihat_riwayat`) beserta santri & sesi. Hanya dalam cakupan AksesTutor
 * (wali kelas perwalian, musyrif kamar binaan, pimpinan unit). Agent tidak dapat memakai Action ini.
 *
 * Input: sesi_id
 */
final class BukaRiwayatTutor extends Action
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function risk(): Risk
    {
        return Risk::R0;
    }

    public function title(): string
    {
        return 'Buka riwayat AI Tutor santri';
    }

    public function permission(): string
    {
        return 'ai_tutor.lihat_riwayat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $sesi = AiTutorSesi::query()->find(self::id($input, 'sesi_id'));

        return ! $actor->isAgent() && ($sesi === null || AksesTutor::boleh($actor, $sesi->santri_id));
    }

    public function rules(array $input): array
    {
        return ['sesi_id' => ['required', 'integer', 'exists:ai_tutor_sesi,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var AiTutorSesi $sesi */
        $sesi = AiTutorSesi::query()->with(['santri', 'mapel'])->findOrFail((int) $input['sesi_id']);

        $this->audit->catatAkses('ai_tutor.lihat_riwayat', 'Membuka riwayat AI Tutor santri', $actor, [
            'santri_id' => $sesi->santri_id, 'ai_tutor_sesi_id' => $sesi->id, 'ditandai' => $sesi->ditandai,
        ]);

        return ActionResult::ok(data: [
            'sesi' => $sesi,
            'pesan' => $sesi->pesan()->orderBy('id')->get()->map(fn (AiTutorPesan $p): array => [
                'peran' => $p->peran, 'isi' => $p->isi, 'di_luar_koridor' => $p->di_luar_koridor, 'waktu' => $p->created_at->format('d/m H:i'),
            ])->all(),
        ]);
    }
}
