<?php

namespace App\Support\Komunikasi;

use App\Enums\StatusSantri;
use App\Models\Pengumuman;
use App\Models\Santri;
use App\Models\User;
use App\Support\Notifikasi\Penerima;
use Illuminate\Database\Eloquent\Builder;

/**
 * Target pengumuman (D-100): {peran: [slug], unit_ids: [id], kelas_ids: [id], wali: bool}.
 * Peran = pengguna aktif berperan tsb (dibatasi unit bila diisi). Wali = wali santri aktif pada kelas/unit target
 * (atau semua santri aktif). Penerima ganda (nomor/akun sama) digabung.
 */
final class TargetPengumuman
{
    /**
     * @param  array<string, mixed>  $target
     * @return list<Penerima>
     */
    public static function penerima(array $target): array
    {
        $hasil = [];
        $peran = array_values(array_filter((array) ($target['peran'] ?? []), 'is_string'));
        $unit = array_map('intval', (array) ($target['unit_ids'] ?? []));
        $kelas = array_map('intval', (array) ($target['kelas_ids'] ?? []));

        if ($peran !== []) {
            User::role($peran)->where('status', User::STATUS_AKTIF)
                ->when($unit !== [], fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereHas('units', fn (Builder $u) => $u->whereIn('units.id', $unit))->orWhereDoesntHave('units')))
                ->get()->each(function (User $u) use (&$hasil): void {
                    $hasil['u'.$u->id] = Penerima::user($u);
                });
        }

        if ((bool) ($target['wali'] ?? false)) {
            Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)
                ->when($kelas !== [], fn (Builder $q) => $q->whereIn('kelas_id', $kelas))
                ->when($kelas === [] && $unit !== [], fn (Builder $q) => $q->whereIn('unit_id', $unit))
                ->with(['wali' => fn ($q) => $q->wherePivot('boleh_terima_notif', true)])
                ->chunkById(200, function ($santri) use (&$hasil): void {
                    foreach ($santri as $s) {
                        foreach (Penerima::waliSantri($s) as $p) {
                            $kunci = $p->userId !== null ? 'u'.$p->userId : 'p'.($p->phone ?? spl_object_id($p));
                            $hasil[$kunci] ??= $p;
                        }
                    }
                });
        }

        return array_values($hasil);
    }

    /** Pengumuman tayang ini ditujukan ke pengguna tsb (untuk umpan di panel/portal). */
    public static function untuk(Pengumuman $p, User $user): bool
    {
        $peran = (array) ($p->target['peran'] ?? []);
        $unit = array_map('intval', (array) ($p->target['unit_ids'] ?? []));

        if ($peran === [] || ! $user->hasAnyRole($peran)) {
            return false;
        }

        $unitUser = $user->units()->pluck('units.id')->all();

        return $unit === [] || $unitUser === [] || array_intersect($unit, $unitUser) !== [];
    }
}
