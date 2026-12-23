<?php

namespace App\Queries\Potensi;

use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Enums\StatusSantri;
use App\Enums\StatusSesiPotensi;
use App\Models\Kelas;
use App\Models\PotensiHasil;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Angket yang menunggu diisi pengguna ini (santri, wali, guru) dan hasil yang boleh dilihat di Portal (Tahap 12E-1). */
final class AngketSaya
{
    /**
     * Sesi aktif untuk satu santri menurut pengisinya.
     *
     * @return list<array{id: int, nama: string, instrumen: string, selesai: Carbon|null, jendela: string, status: StatusLembarPotensi|null, progres: int}>
     */
    public static function portal(Santri $santri, RespondenPotensi $responden, ?int $penilaiId): array
    {
        if ($santri->status !== StatusSantri::Aktif) {
            return [];
        }

        $sesi = self::sesiAktif(AnggotaRombel::kelasIds($santri), $responden);
        $slot = $sesi->mapWithKeys(fn (PotensiSesi $s): array => [$s->id => PotensiLembar::buatSlot($s->id, $santri->id, $responden, $penilaiId)]);
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->whereIn('slot', $slot->values())->get()->keyBy('sesi_id');

        return array_values($sesi->map(fn (PotensiSesi $s): array => [
            'id' => $s->id, 'nama' => $s->nama, 'instrumen' => $s->instrumen->nama, 'selesai' => $s->selesai, 'jendela' => $s->jendela(),
            'status' => $lembar->get($s->id)?->status, 'progres' => $lembar->get($s->id)->progres ?? 0,
        ])->all());
    }

    /**
     * Hasil santri ini yang dibuka lewat `tampil_hasil`. Angket versi wali/guru tidak pernah ditampilkan di Portal.
     *
     * @return Collection<int, PotensiHasil>
     */
    public static function hasil(int $santriId): Collection
    {
        return PotensiHasil::query()->withoutGlobalScope('unit')->with(['sesi', 'instrumen'])
            ->where('santri_id', $santriId)->where('responden', RespondenPotensi::Santri->value)
            ->whereHas('sesi', fn (Builder $q) => $q->withoutGlobalScope('unit')->where('tampil_hasil', true))
            ->latest('dihitung_at')->latest('id')->get()->toBase();
    }

    /**
     * Angket guru per sesi & rombel yang diampu atau diwalikan.
     *
     * @return list<array{sesi: PotensiSesi, kelas: Kelas, santri: list<array{id: int, nama: string, status: StatusLembarPotensi|null, progres: int}>}>
     */
    public static function guru(int $userId): array
    {
        $milik = AksesKelas::kelasMilik($userId);
        $hasil = [];

        foreach (self::sesiAktif($milik, RespondenPotensi::Guru) as $s) {
            $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->where('sesi_id', $s->id)->where('penilai_user_id', $userId)->whereNotNull('slot')->get()->keyBy('santri_id');

            foreach ($s->kelas()->whereIn('id', $milik) as $k) {
                $hasil[] = ['sesi' => $s, 'kelas' => $k, 'santri' => array_values($s->peserta([$k->id])->map(fn (Santri $x): array => [
                    'id' => $x->id, 'nama' => $x->nama, 'status' => $lembar->get($x->id)?->status, 'progres' => $lembar->get($x->id)->progres ?? 0,
                ])->all())];
            }
        }

        return $hasil;
    }

    /**
     * @param  list<int>  $kelasIds
     * @return Collection<int, PotensiSesi>
     */
    private static function sesiAktif(array $kelasIds, RespondenPotensi $responden): Collection
    {
        if ($kelasIds === []) {
            return collect();
        }

        return PotensiSesi::query()->withoutGlobalScope('unit')->with('instrumen')->where('status', StatusSesiPotensi::Aktif->value)->where('responden', $responden->value)
            ->where(function (Builder $q) use ($kelasIds): void {
                foreach ($kelasIds as $id) {
                    $q->orWhereJsonContains('kelas_ids', $id);
                }
            })->orderBy('id')->get()->toBase()->filter(fn (PotensiSesi $s): bool => $s->jendela() !== 'BERAKHIR')->values();
    }
}
