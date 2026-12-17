<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sistem\Integrasi\AmbilNotifikasiApi;
use App\Actions\Sistem\Integrasi\LaporkanHasilNotifikasiApi;
use App\Agent\ActionResult;
use App\Api\Format;
use App\Enums\KanalNotifikasi;
use App\Models\NotifikasiOutbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Polling notifikasi untuk n8n: ambil yang perlu dikirim → laporkan hasil → log (SPEC §12, D-122). */
final class NotifikasiController extends ApiController
{
    public function ambil(Request $request): JsonResponse
    {
        $respons = $this->jalankan($request, app(AmbilNotifikasiApi::class), $request->only(['jenis', 'batas']),
            fn (ActionResult $h): array => array_map(fn (NotifikasiOutbox $n): array => Format::notifikasiPoll($n), $h->data['notifikasi']), 200);

        return $respons;
    }

    public function hasil(Request $request, int $notifikasi): JsonResponse
    {
        return $this->jalankan($request, app(LaporkanHasilNotifikasiApi::class), ['notifikasi_outbox_id' => $notifikasi] + $request->only(['status', 'ref_penyedia', 'galat']),
            fn (ActionResult $h): array => Format::notifikasiLog(NotifikasiOutbox::query()->findOrFail($notifikasi)), 200);
    }

    public function log(Request $request): JsonResponse
    {
        $this->wajibIzin($request, 'api.poll');
        $q = NotifikasiOutbox::query()->where('kanal', KanalNotifikasi::Api->value)
            ->when($this->filterTeks($request, 'status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($this->filterTeks($request, 'jenis'), fn (Builder $q, string $j) => $q->where('jenis', $j))
            ->when($this->filterTanggal($request, 'sejak'), fn (Builder $q, $t) => $q->where('created_at', '>=', $t->startOfDay()))
            ->orderBy('id');

        return $this->koleksi($request, $q, fn (NotifikasiOutbox $n): array => Format::notifikasiLog($n));
    }
}
