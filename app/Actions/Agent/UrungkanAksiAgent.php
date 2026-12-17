<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\AuditLogger;
use App\Agent\Risk;

/**
 * Agent mengurungkan aksi R1 miliknya sendiri dalam 24 jam (SPEC §13.5, tool `agent_undo`). R1.
 * Hanya baris audit milik token yang sama dan Action yang mengimplementasikan `DapatDiurungkan`.
 *
 * Input: audit_log_id
 */
final class UrungkanAksiAgent extends Action
{
    /** action key → kelas Action yang mendukung undo. */
    public const DIDUKUNG = [
        'komunikasi.pengumuman.simpan_pengumuman' => SimpanPengumuman::class,
        'tahfidz.catat_setoran_hafalan' => CatatSetoranHafalan::class,
    ];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Urungkan aksi agent';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $audit = app(AuditLogger::class)->jejak(self::id($input, 'audit_log_id'));

        return $actor->isAgent() && ($audit === null || $audit->agentTokenId === $actor->agentTokenId);
    }

    public function rules(array $input): array
    {
        return ['audit_log_id' => ['required', 'integer', 'exists:audit_logs,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $logger = app(AuditLogger::class);
        $audit = $logger->jejak((int) $input['audit_log_id']);

        if ($audit === null) {
            return ActionResult::rejected('Baris audit tidak ditemukan.');
        }

        if ($audit->createdAt->lt(now()->subDay())) {
            return ActionResult::rejected('Batas waktu urungkan (24 jam) sudah lewat.');
        }

        if ($logger->sudahDiurungkan($this->key(), $audit->id)) {
            return ActionResult::rejected('Aksi ini sudah diurungkan.');
        }

        $kelas = self::DIDUKUNG[$audit->action] ?? null;
        $action = $kelas === null ? null : app($kelas);

        if (! $action instanceof DapatDiurungkan) {
            return ActionResult::rejected('Aksi ini tidak mendukung urungkan otomatis. Hubungi penanggung jawab untuk koreksi manual.');
        }

        return $action->urungkan($audit, $actor);
    }
}
