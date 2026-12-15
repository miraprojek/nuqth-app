<?php

namespace App\Actions\Koperasi;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Models\Santri;
use App\Models\TopupRequest;
use App\Models\Wali;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Permintaan top-up saldo santri. Wali hanya untuk santri yang terhubung dengannya; petugas koperasi boleh untuk
 * siapa saja (setoran tunai di loket). Saldo baru bertambah setelah diverifikasi bendahara. R1.
 *
 * Input: santri_id, jumlah, metode (transfer|tunai), tanggal_transfer?, catatan?
 */
final class AjukanTopup extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan top-up saldo';
    }

    public function permission(): string
    {
        return 'koperasi.topup_ajukan';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->can('koperasi.topup_verifikasi') || $actor->can('koperasi.kelola')) {
            return true;
        }

        return parent::authorize($actor, $input) && $this->wali($actor, self::id($input, 'santri_id')) !== null;
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'jumlah' => ['required', 'integer', 'min:10000', 'max:10000000'],
            'metode' => ['required', Rule::in(['transfer', 'tunai'])],
            'tanggal_transfer' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $wali = $this->wali($actor, $santri->id);

        if (TopupRequest::query()->where('santri_id', $santri->id)->where('status', StatusDokumen::Menunggu->value)->count() >= 3) {
            return ActionResult::rejected('Masih ada 3 permintaan top-up menunggu verifikasi.');
        }

        $t = TopupRequest::query()->create([
            'nomor' => Penomoran::berikut('topup_request', 'TU-'.Carbon::today()->format('Ym').'-', 5),
            'santri_id' => $santri->id, 'unit_id' => $santri->unit_id, 'wali_id' => $wali?->id, 'jumlah' => (int) $input['jumlah'],
            'metode' => $input['metode'], 'tanggal_transfer' => $input['tanggal_transfer'] ?? null, 'catatan' => $input['catatan'] ?? null,
            'status' => StatusDokumen::Menunggu,
        ]);

        return ActionResult::ok(data: ['id' => $t->id, 'nomor' => $t->nomor], subject: $t, before: [], after: ['nomor' => $t->nomor, 'jumlah' => $t->jumlah, 'metode' => $t->metode],
            message: "Permintaan top-up {$t->nomor} ".Rupiah::format($t->jumlah).' menunggu verifikasi.');
    }

    private function wali(Actor $actor, ?int $santriId): ?Wali
    {
        if ($actor->userId === null || $santriId === null) {
            return null;
        }

        return Wali::query()->withoutGlobalScopes()->where('user_id', $actor->userId)
            ->whereHas('santri', fn ($q) => $q->withoutGlobalScopes()->whereKey($santriId))->first();
    }
}
