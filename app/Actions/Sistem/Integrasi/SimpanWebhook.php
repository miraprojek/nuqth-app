<?php

namespace App\Actions\Sistem\Integrasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\WebhookLangganan;
use App\Support\Integrasi\UrlAman;
use App\Support\Integrasi\Webhook;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Buat/ubah langganan webhook keluar (D-123). Saat dibuat, rahasia HMAC dikembalikan SEKALI di `data.rahasia`.
 * URL wajib https & publik (penjaga SSRF). R3: tidak tersedia untuk AI agent.
 *
 * Input: webhook_langganan_id?, nama, url, event[], is_aktif?
 */
final class SimpanWebhook extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Simpan webhook keluar';
    }

    public function permission(): string
    {
        return 'api.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'webhook_langganan_id' => ['nullable', 'integer', Rule::exists('webhook_langganan', 'id')->whereNull('deleted_at')],
            'nama' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500', 'url', function (string $a, mixed $v, \Closure $gagal): void {
                $pesan = is_string($v) ? UrlAman::periksa($v) : 'URL tidak valid.';
                if ($pesan !== null) {
                    $gagal($pesan);
                }
            }],
            'event' => ['required', 'array', 'min:1'],
            'event.*' => ['string', 'distinct', Rule::in(Webhook::event())],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = ['nama' => $input['nama'], 'url' => $input['url'], 'event' => array_values(array_map('strval', $input['event']))];

        if (! empty($input['webhook_langganan_id'])) {
            $w = WebhookLangganan::query()->lockForUpdate()->findOrFail((int) $input['webhook_langganan_id']);
            $sebelum = $w->only(['nama', 'url', 'event', 'is_aktif']);
            $w->fill([...$data, 'is_aktif' => (bool) ($input['is_aktif'] ?? $w->is_aktif)]);
            if ($w->is_aktif && ! $w->getOriginal('is_aktif')) {
                $w->gagal_beruntun = 0;
            }
            $w->save();

            return ActionResult::ok(data: ['id' => $w->id], subject: $w, before: $sebelum, after: $w->only(['nama', 'url', 'event', 'is_aktif']), message: 'Webhook diperbarui.');
        }

        $rahasia = 'whsec_'.Str::random(40);
        $w = WebhookLangganan::query()->create([...$data, 'rahasia' => $rahasia, 'is_aktif' => (bool) ($input['is_aktif'] ?? true)]);

        return ActionResult::ok(data: ['id' => $w->id, 'rahasia' => $rahasia], subject: $w, before: [], after: $w->only(['nama', 'url', 'event', 'is_aktif']),
            message: 'Webhook dibuat. Salin rahasia sekarang: tidak dapat ditampilkan lagi.');
    }
}
