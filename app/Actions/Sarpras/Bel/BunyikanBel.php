<?php

namespace App\Actions\Sarpras\Bel;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BelLog;
use App\Models\BelSuara;
use Illuminate\Support\Facades\Storage;

/**
 * Bunyikan bel manual (darurat, apel, pengumuman suara). Layar Bel mengambilnya pada polling berikutnya
 * (≤15 detik). R1. Input: label, bel_suara_id?, teks_tts?, unit_id?
 */
final class BunyikanBel extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Bunyikan bel manual';
    }

    public function permission(): string
    {
        return 'bel.bunyikan';
    }

    public function feature(): string
    {
        return 'bel_digital';
    }

    public function rules(array $input): array
    {
        return [
            'label' => ['required', 'string', 'max:100'],
            'bel_suara_id' => ['required_without:teks_tts', 'nullable', 'integer', 'exists:bel_suara,id'],
            'teks_tts' => ['required_without:bel_suara_id', 'nullable', 'string', 'max:500'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public static function audioUrl(?BelSuara $suara): ?string
    {
        return $suara !== null && $suara->jenis === 'audio' && filled($suara->berkas) ? Storage::disk('public')->url((string) $suara->berkas) : null;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $suara = isset($input['bel_suara_id']) ? BelSuara::query()->find((int) $input['bel_suara_id']) : null;
        $log = BelLog::query()->create([
            'unit_id' => $input['unit_id'] ?? null, 'bel_jadwal_id' => null, 'tanggal' => today()->toDateString(), 'dibunyikan_pada' => now(),
            'label' => $input['label'], 'jenis' => 'manual', 'audio_url' => self::audioUrl($suara),
            'teks_tts' => ($input['teks_tts'] ?? null) ?: ($suara?->jenis === 'tts' ? $suara->teks_tts : null), 'user_id' => $actor->userId,
        ]);

        return ActionResult::ok(data: ['id' => $log->id], subject: $log, before: [], after: ['label' => $log->label, 'jenis' => 'manual'], message: "Bel \"{$log->label}\" dibunyikan.");
    }
}
