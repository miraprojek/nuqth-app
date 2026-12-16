<?php

namespace App\Support\Portal;

use App\Enums\StatusSantri;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Konteks Portal Santri & Wali (SPEC §11; D-118): siapa pengguna portal dan santri mana yang sedang dilihat.
 * Santri hanya dirinya; wali hanya anak yang terhubung di `santri_wali`. Pilihan anak (`?anak=`) selalu
 * divalidasi terhadap daftar itu — isolasi data antar-keluarga ditegakkan di sini dan di setiap Action portal.
 */
final class KonteksPortal
{
    public const SESI_ANAK = 'portal.anak_id';

    /** @var Collection<int, Santri>|null */
    private ?Collection $anak = null;

    private ?Santri $aktif = null;

    public function __construct(public readonly User $user) {}

    public function peran(): string
    {
        return $this->user->hasRole('wali_santri') ? 'wali' : 'santri';
    }

    public function isWali(): bool
    {
        return $this->peran() === 'wali';
    }

    public function wali(): ?Wali
    {
        return $this->isWali() ? Wali::query()->withoutGlobalScopes()->where('user_id', $this->user->id)->first() : null;
    }

    /** @return Collection<int, Santri> */
    public function anak(): Collection
    {
        if ($this->anak !== null) {
            return $this->anak;
        }

        $q = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->with('kelas')->orderBy('nama');
        $this->anak = $this->isWali()
            ? $q->whereIn('id', DB::table('santri_wali as sw')->join('wali as w', 'w.id', '=', 'sw.wali_id')->whereNull('w.deleted_at')
                ->where('w.user_id', $this->user->id)->pluck('sw.santri_id'))->get()
            : $q->where('user_id', $this->user->id)->limit(1)->get();

        return $this->anak;
    }

    /** Santri yang sedang dilihat; null bila akun belum terhubung ke santri mana pun. */
    public function santri(): ?Santri
    {
        if ($this->aktif !== null) {
            return $this->aktif;
        }

        $anak = $this->anak();
        $pilih = (int) session(self::SESI_ANAK, 0);

        return $this->aktif = $anak->firstWhere('id', $pilih)
            ?? $anak->firstWhere('status', StatusSantri::Aktif)
            ?? $anak->first();
    }

    /** Ganti anak yang dilihat; false bila id bukan anak pengguna ini. */
    public function pilih(int $santriId): bool
    {
        $s = $this->anak()->firstWhere('id', $santriId);
        if ($s === null) {
            return false;
        }

        session([self::SESI_ANAK => $s->id]);
        $this->aktif = $s;

        return true;
    }

    public function milik(int $santriId): bool
    {
        return $this->anak()->contains('id', $santriId);
    }
}
