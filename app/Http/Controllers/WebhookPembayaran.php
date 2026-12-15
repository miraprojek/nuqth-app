<?php

namespace App\Http\Controllers;

use App\Actions\Keuangan\ProsesWebhookPembayaran;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Integrations\Payment\GagalGateway;
use App\Integrations\Payment\PaymentGateways;
use App\Models\PaymentGatewayEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Endpoint webhook gateway (SPEC §7.6, D-083): simpan mentah → verifikasi signature → proses idempoten lewat Action.
 * Webhook bersignature salah disimpan dengan kunci acak (tidak bisa "mengunci" event_id asli) dan dijawab 403.
 */
final class WebhookPembayaran extends Controller
{
    public function __invoke(Request $request, string $gateway, PaymentGateways $gateways, ActionRunner $runner): JsonResponse
    {
        abort_unless($gateways->dikenal($gateway), 404);
        $driver = $gateways->driver($gateway);
        $payload = $request->json()->all();
        $valid = $driver->verifikasi($request);

        try {
            $n = $driver->uraikan($payload);
        } catch (GagalGateway) {
            $n = null;
        }

        if (! $valid || $n === null) {
            PaymentGatewayEvent::query()->create([
                'gateway' => $gateway, 'event_id' => 'tolak:'.Str::uuid(), 'order_id' => mb_substr((string) ($payload['order_id'] ?? $payload['external_id'] ?? ''), 0, 60) ?: null,
                'payload' => $payload, 'signature_valid' => $valid, 'hasil' => $valid ? 'galat' : 'ditolak_signature',
                'galat' => $valid ? 'Payload tidak dikenali.' : 'Signature tidak valid.', 'diproses_pada' => now(),
            ]);

            return response()->json(['ok' => false, 'pesan' => $valid ? 'Payload tidak dikenali.' : 'Signature tidak valid.'], $valid ? 422 : 403);
        }

        try {
            $event = PaymentGatewayEvent::query()->create([
                'gateway' => $gateway, 'event_id' => $n->eventId, 'order_id' => $n->orderId, 'status_gateway' => $n->statusAsli,
                'jumlah' => $n->jumlah, 'payload' => $payload, 'signature_valid' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            $event = PaymentGatewayEvent::query()->where('gateway', $gateway)->where('event_id', $n->eventId)->firstOrFail();

            if ($event->hasil !== null) {
                return response()->json(['ok' => true, 'hasil' => 'duplikat']);
            }
        }

        $hasil = $runner->run(app(ProsesWebhookPembayaran::class), Actor::system(), ['event_id' => $event->id]);

        return response()->json(['ok' => $hasil->isOk(), 'hasil' => $hasil->data['hasil'] ?? null], $hasil->isOk() ? 200 : 500);
    }
}
