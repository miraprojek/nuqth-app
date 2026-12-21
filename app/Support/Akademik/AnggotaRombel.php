<?php

namespace App\Support\Akademik;

use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Enums\TipeRombel;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Models\Unit;
use Illuminate\Contracts\Database\Query\Builder as KueriDasar;
use Illuminate\Support\Facades\DB;

/**
 * Keanggotaan dua rombel (Tahap 12B, D-135). Satu sumber untuk "siapa peserta rombel ini" dan
 * "rombel aktif santri ini": `santri.kelas_id` = rombel utama, `kelas_santri` aktif = semua rombelnya.
 */
final class AnggotaRombel
{
    /**
     * Batasi kueri santri ke peserta rombel tertentu, baik lewat rombel utama maupun rombel keduanya.
     *
     * @template T of KueriDasar
     *
     * @param  T  $kueri
     * @param  list<int>  $kelasIds
     * @return T
     */
    public static function saring(KueriDasar $kueri, array $kelasIds, string $tabel = 'santri'): KueriDasar
    {
        return $kueri->where(fn (KueriDasar $q) => $q
            ->whereIn("{$tabel}.kelas_id", $kelasIds)
            ->orWhereIn("{$tabel}.id", DB::table('kelas_santri')
                ->where('status', StatusKelasSantri::Aktif->value)->whereIn('kelas_id', $kelasIds)->select('santri_id')));
    }

    /**
     * Semua rombel aktif santri ini (utama lebih dulu).
     *
     * @return list<int>
     */
    public static function kelasIds(Santri $santri): array
    {
        $ids = DB::table('kelas_santri')->where('santri_id', $santri->id)
            ->where('status', StatusKelasSantri::Aktif->value)->orderBy('id')->pluck('kelas_id')
            ->map(fn (mixed $id): int => (int) $id);

        return ($santri->kelas_id === null ? $ids : $ids->prepend((int) $santri->kelas_id))->unique()->values()->all();
    }

    /**
     * Jumlah santri aktif per rombel (rombel utama + rombel kedua).
     *
     * @param  list<int>  $kelasIds
     * @return array<int, int>
     */
    public static function jumlah(array $kelasIds): array
    {
        $dasar = fn () => DB::table('santri')->whereNull('santri.deleted_at')->where('santri.status', StatusSantri::Aktif->value);

        $utama = $dasar()->whereIn('kelas_id', $kelasIds)->select(['santri.id as santri_id', 'santri.kelas_id']);
        $kedua = $dasar()->join('kelas_santri as ks', 'ks.santri_id', '=', 'santri.id')
            ->where('ks.status', StatusKelasSantri::Aktif->value)->whereIn('ks.kelas_id', $kelasIds)->select(['santri.id as santri_id', 'ks.kelas_id']);

        // UNION (bukan UNION ALL) menghapus baris ganda rombel utama yang juga tercatat di pivot.
        return DB::query()->fromSub($utama->union($kedua), 'a')->groupBy('kelas_id')->selectRaw('kelas_id, count(*) as n')
            ->pluck('n', 'kelas_id')->map(fn (mixed $n): int => (int) $n)->all();
    }

    /**
     * Setel ulang `santri.kelas_id` dari baris aktifnya: rombel di unit asal (tipe bawaan unit itu lebih dulu),
     * atau rombel aktif yang tersisa. Dipanggil setiap kali baris `kelas_santri` berubah.
     */
    public static function segarkanUtama(Santri $santri): void
    {
        $tipeUnit = TipeRombel::bawaan(Unit::query()->withoutGlobalScopes()->find($santri->unit_id)?->jenjang);

        $utama = KelasSantri::query()->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('santri_id', $santri->id)->where('status', StatusKelasSantri::Aktif->value)->orderBy('id')->get()
            ->sortBy(fn (KelasSantri $b): int => ($b->kelas->unit_id === $santri->unit_id ? 0 : 2) + ($b->tipe_rombel === $tipeUnit ? 0 : 1))
            ->first();

        if ($santri->kelas_id !== $utama?->kelas_id) {
            $santri->update(['kelas_id' => $utama?->kelas_id]);
        }
    }

    /**
     * Rombel aktif santri per tipe, untuk identitas ganda di profil/portal.
     *
     * @return array<string, Kelas> kunci = nilai TipeRombel
     */
    public static function perTipe(Santri $santri): array
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->with(['unit' => fn ($q) => $q->withoutGlobalScopes(), 'tahunAjaran' => fn ($q) => $q->withoutGlobalScopes(), 'waliKelas' => fn ($q) => $q->withoutGlobalScopes()->with('user'), 'ruang' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereIn('id', self::kelasIds($santri))->get()->keyBy(fn (Kelas $k): string => $k->tipe_rombel->value);

        // Urutan tetap: pondok lalu formal.
        return array_filter([
            TipeRombel::PondokTmi->value => $kelas->get(TipeRombel::PondokTmi->value),
            TipeRombel::Formal->value => $kelas->get(TipeRombel::Formal->value),
        ]);
    }
}
