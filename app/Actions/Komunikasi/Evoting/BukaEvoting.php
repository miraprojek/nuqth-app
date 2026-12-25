<?php

namespace App\Actions\Komunikasi\Evoting;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Enums\StatusSantri;
use App\Models\Evoting;
use App\Models\EvotingPemilih;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Buka pemilihan (D-098): buat kunci rahasia HMAC (terenkripsi, dihapus saat dihitung) dan daftar pemilih tetap
 * beserta kode kartu pemilih 8 karakter (hanya hash yang dipakai untuk mencocokkan). R2.
 */
final class BukaEvoting extends Action
{
    use CakupanUnit;

    private const HURUF = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Buka e-voting';
    }

    public function permission(): string
    {
        return 'evoting.kelola';
    }

    public function feature(): string
    {
        return 'evoting';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Evoting::class, self::id($input, 'evoting_id'));
    }

    public function rules(array $input): array
    {
        return ['evoting_id' => ['required', 'integer', 'exists:evoting,id']];
    }

    public static function hashKode(string $kode): string
    {
        return hash('sha256', 'evoting-kode:'.strtoupper(trim($kode)));
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $e = Evoting::query()->with('kandidat')->lockForUpdate()->findOrFail((int) $input['evoting_id']);

        if ($e->status !== StatusLayanan::Draf) {
            return ActionResult::rejected('Pemilihan ini sudah dibuka atau selesai.');
        }

        $c = (array) $e->cakupan;
        $santri = collect();

        if (($c['kelas_ids'] ?? []) !== [] || (bool) ($c['semua_santri'] ?? false)) {
            $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)
                ->when(($c['kelas_ids'] ?? []) !== [], fn (Builder $q) => $q->anggotaRombel(array_map('intval', $c['kelas_ids'])))
                ->when(($c['kelas_ids'] ?? []) === [] && $e->unit_id !== null, fn (Builder $q) => $q->where('unit_id', $e->unit_id))
                ->pluck('id');
        }

        $users = ($c['peran'] ?? []) !== [] ? User::role($c['peran'])->where('status', User::STATUS_AKTIF)->pluck('id') : collect();

        if ($santri->isEmpty() && $users->isEmpty()) {
            return ActionResult::rejected('Tidak ada pemilih dalam cakupan yang ditentukan.');
        }

        foreach ($santri as $id) {
            $this->tambahPemilih($e, ['santri_id' => (int) $id]);
        }
        foreach ($users as $id) {
            $this->tambahPemilih($e, ['user_id' => (int) $id]);
        }

        $e->forceFill(['rahasia' => base64_encode(random_bytes(32)), 'status' => StatusLayanan::Dibuka, 'mulai' => $e->mulai ?? now()])->save();

        return ActionResult::ok(data: ['id' => $e->id, 'pemilih' => $santri->count() + $users->count()], subject: $e, before: ['status' => 'draf'],
            after: ['status' => 'dibuka', 'pemilih' => $santri->count() + $users->count()], message: 'Pemilihan dibuka untuk '.($santri->count() + $users->count()).' pemilih.');
    }

    /** @param  array<string, int>  $kunci */
    private function tambahPemilih(Evoting $e, array $kunci): void
    {
        do {
            $kode = '';
            for ($i = 0; $i < 8; $i++) {
                $kode .= self::HURUF[random_int(0, strlen(self::HURUF) - 1)];
            }
        } while (EvotingPemilih::query()->where('kode_hash', self::hashKode($kode))->exists());

        EvotingPemilih::query()->firstOrCreate(['evoting_id' => $e->id, ...$kunci], ['kode' => $kode, 'kode_hash' => self::hashKode($kode), 'sudah_memilih' => false]);
    }
}
