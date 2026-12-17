<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KanalNotifikasi;
use App\Enums\StatusOutbox;
use App\Models\NotifikasiOutbox;

/**
 * Polling notifikasi untuk integrasi (n8n, D-122): sewa baris outbox kanal `api` yang jatuh waktu selama
 * `nuqth.api.poll_sewa_menit`. Baris tersewa tidak diberikan ke pemanggil lain sampai dilaporkan atau sewa
 * habis. Hanya untuk token REST API. R1. Input: jenis[] (opsional), batas (1–100, bawaan 50).
 */
final class AmbilNotifikasiApi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ambil notifikasi integrasi (polling)';
    }

    public function permission(): string
    {
        return 'api.poll';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isApi() && parent::authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['nullable', 'array', 'max:30'],
            'jenis.*' => ['string', 'max:60'],
            'batas' => ['nullable', 'integer', 'between:1,'.(int) config('nuqth.api.poll_maks', 100)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sekarang = now()->startOfSecond();
        $habis = $sekarang->copy()->subMinutes((int) config('nuqth.api.poll_sewa_menit', 10));
        $jenis = array_values(array_filter((array) ($input['jenis'] ?? []), 'is_string'));

        $bebas = fn ($q) => $q->whereNull('diambil_pada')->orWhere('diambil_pada', '<', $habis);
        $calon = NotifikasiOutbox::query()->where('kanal', KanalNotifikasi::Api->value)->where('status', StatusOutbox::Menunggu->value)
            ->where('jadwal_kirim', '<=', $sekarang)->where($bebas)
            ->when($jenis !== [], fn ($q) => $q->whereIn('jenis', $jenis))
            ->orderByRaw("CASE WHEN prioritas = 'tinggi' THEN 0 ELSE 1 END")->orderBy('id')
            ->limit((int) ($input['batas'] ?? 50))->pluck('id');

        if ($calon->isEmpty()) {
            return ActionResult::ok(data: ['notifikasi' => []], message: 'Tidak ada notifikasi yang perlu dikirim.');
        }

        // Klaim atomik: hanya baris yang masih bebas yang tersewa (pemanggil paralel tidak mendapat baris sama).
        NotifikasiOutbox::query()->whereIn('id', $calon)->where($bebas)->update(['diambil_pada' => $sekarang, 'diambil_token_id' => $actor->apiTokenId]);
        $baris = NotifikasiOutbox::query()->whereIn('id', $calon)->where('diambil_token_id', $actor->apiTokenId)->where('diambil_pada', $sekarang)->orderBy('id')->get();

        return ActionResult::ok(
            data: ['notifikasi' => $baris->all()],
            before: [],
            after: ['jumlah' => $baris->count(), 'ids' => $baris->pluck('id')->all()],
            message: "{$baris->count()} notifikasi diambil.",
        );
    }
}
