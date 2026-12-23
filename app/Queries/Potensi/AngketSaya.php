<?php

namespace App\Queries\Potensi;

use App\Agent\Actor;
use App\Enums\RespondenPotensi;
use App\Enums\StatusLembarPotensi;
use App\Enums\StatusSantri;
use App\Enums\StatusSesiPotensi;
use App\Models\PotensiHasil;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesKelas;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Angket yang menunggu diisi pengguna ini (santri, wali, guru) dan hasil yang boleh dilihat di Portal (Tahap 12E-1). */
final class AngketSaya
{
    /**
     * Sesi aktif untuk satu santri menurut pengisinya.
     *
     * @return list<array{id: int, nama: string, instrumen: string, selesai: Carbon|null, jendela: string, izin: bool, status: StatusLembarPotensi|null, progres: int}>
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
            'izin' => PersetujuanPotensi::aktif($santri->id, $s->instrumen->jenis_analisis),
            'status' => $lembar->get($s->id)?->status, 'progres' => $lembar->get($s->id)->progres ?? 0,
        ])->all());
    }

    /**
     * Hasil santri ini yang dibuka lewat `tampil_hasil` dan persetujuannya masih berlaku. Angket versi wali/guru tidak pernah
     * ditampilkan di Portal. Wali melihat EQ, SQ, dan penalaran hanya lewat profil yang sudah disetujui BK (D-198).
     *
     * @return Collection<int, PotensiHasil>
     */
    public static function hasil(int $santriId, bool $wali): Collection
    {
        return PersetujuanPotensi::saring(PotensiHasil::query()->withoutGlobalScope('unit'))->with(['sesi', 'instrumen'])
            ->when($wali, fn (Builder $q) => $q->whereNotIn('jenis_analisis', array_keys(PersetujuanPotensi::CAKUPAN)))
            ->where('santri_id', $santriId)->where('responden', RespondenPotensi::Santri->value)
            ->whereHas('sesi', fn (Builder $q) => $q->withoutGlobalScope('unit')->where('tampil_hasil', true))
            ->latest('dihitung_at')->latest('id')->get()->toBase();
    }

    /**
     * Angket pengamatan staf: guru per rombel yang diampu, wali asuh per kamar binaan, dan wali kelas per kelas perwalian.
     *
     * @return list<array{sesi: PotensiSesi, judul: string, santri: list<array{id: int, nama: string, izin: bool, status: StatusLembarPotensi|null, progres: int}>}>
     */
    public static function staf(Actor $actor): array
    {
        $milik = AksesKelas::kelasMilik((int) $actor->userId);
        $wali = AksesPotensi::kelasWali($actor);
        $binaan = AksesPotensi::santriBinaan($actor);
        $hasil = [];

        foreach (self::sesiAktif($milik, RespondenPotensi::Guru) as $s) {
            foreach ($s->kelas()->whereIn('id', $milik) as $k) {
                $hasil[] = self::blok($actor, $s, $k->nama, $s->peserta([$k->id]));
            }
        }

        $kelasBinaan = Santri::query()->withoutGlobalScopes()->whereIn('id', $binaan)->get()->flatMap(fn (Santri $s): array => AnggotaRombel::kelasIds($s))->all();

        foreach (self::sesiAktif(array_values(array_unique([...$wali, ...$kelasBinaan])), RespondenPotensi::WaliAsuh) as $s) {
            $kamar = $s->peserta()->whereIn('id', $binaan)->values();

            if ($kamar->isNotEmpty()) {
                $hasil[] = self::blok($actor, $s, 'Kamar binaan', $kamar);
            }

            foreach ($s->kelas()->whereIn('id', $wali) as $k) {
                $hasil[] = self::blok($actor, $s, $k->nama, $s->peserta([$k->id])->whereNotIn('id', $binaan)->values());
            }
        }

        return $hasil;
    }

    /**
     * @param  Collection<int, Santri>  $santri
     * @return array{sesi: PotensiSesi, judul: string, santri: list<array{id: int, nama: string, izin: bool, status: StatusLembarPotensi|null, progres: int}>}
     */
    private static function blok(Actor $actor, PotensiSesi $s, string $judul, Collection $santri): array
    {
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->where('sesi_id', $s->id)->where('penilai_user_id', $actor->userId)->whereNotNull('slot')->get()->keyBy('santri_id');

        return ['sesi' => $s, 'judul' => $judul, 'santri' => array_values($santri->map(fn (Santri $x): array => [
            'id' => $x->id, 'nama' => $x->nama, 'izin' => PersetujuanPotensi::aktif($x->id, $s->instrumen->jenis_analisis),
            'status' => $lembar->get($x->id)?->status, 'progres' => $lembar->get($x->id)->progres ?? 0,
        ])->all())];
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
