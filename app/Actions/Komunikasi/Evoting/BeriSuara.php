<?php

namespace App\Actions\Komunikasi\Evoting;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Evoting;
use App\Models\EvotingKandidat;
use App\Models\EvotingPemilih;
use App\Models\EvotingSuara;
use App\Models\Santri;
use Ramsey\Uuid\Uuid;

/**
 * Beri suara (D-098) — satu pemilih satu suara, rahasia. Pemilih dikenali dari kode kartu (halaman publik/kiosk)
 * atau akun yang masuk. Suara disimpan hanya dengan pemilih_hash = HMAC(rahasia pemilihan, id pemilih): tidak ada
 * kolom yang menautkan suara ke pemilih, dan setelah dihitung rahasia dihapus sehingga tautan tidak bisa
 * dibangun ulang. Audit hanya mencatat "memberi suara", bukan pilihannya. R1.
 *
 * Input: evoting_id, evoting_kandidat_id, kode_pemilih? (wajib bila tidak masuk). Pilihan & kode tidak masuk audit (Masker).
 */
final class BeriSuara extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Beri suara';
    }

    public function feature(): string
    {
        return 'evoting';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        // Pemilih publik (kartu kode) atau pengguna berizin pilih; keanggotaan daftar pemilih dicek di handle.
        return ! $actor->isAgent() && (filled($input['kode_pemilih'] ?? null) || $actor->can('evoting.pilih'));
    }

    public function rules(array $input): array
    {
        return [
            'evoting_id' => ['required', 'integer', 'exists:evoting,id'],
            'evoting_kandidat_id' => ['required', 'integer'],
            'kode_pemilih' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $e = Evoting::query()->findOrFail((int) $input['evoting_id']);

        if ($e->status !== StatusLayanan::Dibuka || ($e->selesai !== null && $e->selesai->isPast()) || ($e->mulai !== null && $e->mulai->isFuture())) {
            return ActionResult::rejected('Pemilihan tidak sedang berlangsung.');
        }

        if (! EvotingKandidat::query()->where('evoting_id', $e->id)->whereKey((int) $input['evoting_kandidat_id'])->exists()) {
            return ActionResult::rejected('Kandidat tidak valid.');
        }

        $q = EvotingPemilih::query()->where('evoting_id', $e->id)->lockForUpdate();
        $pemilih = filled($input['kode_pemilih'] ?? null)
            ? $q->where('kode_hash', BukaEvoting::hashKode((string) $input['kode_pemilih']))->first()
            : ($actor->userId !== null ? $q->where(fn ($w) => $w->where('user_id', $actor->userId)
                ->orWhereIn('santri_id', Santri::query()->withoutGlobalScopes()->where('user_id', $actor->userId)->select('id')))->first() : null);

        if ($pemilih === null) {
            return ActionResult::rejected('Anda tidak terdaftar sebagai pemilih atau kode salah.');
        }

        if ($pemilih->sudah_memilih) {
            return ActionResult::rejected('Suara Anda sudah tercatat. Satu pemilih hanya satu suara.');
        }

        EvotingSuara::query()->create(['id' => Uuid::uuid4()->toString(), 'evoting_id' => $e->id, 'evoting_kandidat_id' => (int) $input['evoting_kandidat_id'],
            'pemilih_hash' => hash_hmac('sha256', "pemilih:{$pemilih->id}", (string) $e->rahasia)]);
        $pemilih->forceFill(['sudah_memilih' => true])->save();

        return ActionResult::ok(data: ['tercatat' => true], subject: $e, before: [], after: ['memberi_suara' => true], message: 'Terima kasih, suara Anda tercatat.');
    }
}
