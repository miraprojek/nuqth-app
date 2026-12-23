<?php

namespace App\Queries\Potensi;

use App\Agent\Actor;
use App\Enums\RespondenPotensi;
use App\Enums\StatusSesiPotensi;
use App\Models\Kelas;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Database\Eloquent\Builder;

/** Dasbor KM: hasil terbaru tiap santri pada tahun ajaran aktif (SPEK-ANALISIS-POTENSI §A7). */
final class DasborPotensi
{
    /**
     * @return array{santri: int, flag: int, dimensi: list<array<string, mixed>>, jk: array<string, array{n: int, rata: array<string, float|null>}>, progres: list<array{kelas: string, sesi: string, selesai: int, peserta: int}>, tahun: string|null, sesi_aktif: int}
     */
    public static function untuk(Actor $actor, ?int $unitId = null, ?int $kelasId = null): array
    {
        $aktif = fn (Builder $q) => $q->withoutGlobalScope('unit')->whereHas('tahunAjaran', fn (Builder $t) => $t->withoutGlobalScopes()->where('is_aktif', true))
            ->when($unitId !== null, fn (Builder $w) => $w->where('unit_id', $unitId));

        $hasil = AksesPotensi::hasil($actor)->with(['santri', 'instrumen', 'sesi.tahunAjaran'])->diri()->whereHas('sesi', $aktif)
            ->when($kelasId !== null, fn (Builder $q) => $q->rombel([(int) $kelasId]))
            ->orderBy('dihitung_at')->orderBy('id')->get()->toBase()->keyBy('santri_id')->values();

        // Salinan instrumen unit tetap memakai delapan kode dimensi yang sama, jadi satu instrumen cukup sebagai acuan nama.
        $instrumen = $hasil->last()->instrumen ?? PotensiInstrumen::query()->withoutGlobalScope('unit')->whereNull('unit_id')->where('kode', 'KM')->firstOrFail();
        $jk = [];

        foreach (['L' => 'Putra', 'P' => 'Putri'] as $kode => $label) {
            $milik = $hasil->filter(fn (PotensiHasil $h): bool => $h->santri->jk->value === $kode)->values();
            $jk[$label] = ['n' => $milik->count(), 'rata' => array_column(RekapPotensi::agregat($milik, $instrumen), 'rata', 'kode')];
        }

        $progres = [];
        $sesi = AksesPotensi::sesi($actor)->tap($aktif)->with('instrumen')->where('status', '!=', StatusSesiPotensi::Draft->value)
            ->where('responden', RespondenPotensi::Santri->value)->whereHas('instrumen', fn (Builder $q) => $q->withoutGlobalScope('unit')->where('jenis_analisis', 'KM'))->latest('id')->limit(12)->get();

        foreach ($sesi as $s) {
            $boleh = AksesPotensi::kelasSesi($actor, $s);

            foreach ($s->kelas()->whereIn('id', $kelasId === null ? $boleh : array_intersect($boleh, [$kelasId])) as $k) {
                /** @var Kelas $k */
                $progres[] = ['kelas' => $k->nama, 'sesi' => $s->nama, ...self::kemajuan($s, $k->id)];
            }
        }

        return [
            'santri' => $hasil->count(), 'flag' => $hasil->filter(fn (PotensiHasil $h): bool => $h->flag_kualitas !== [])->count(),
            'dimensi' => RekapPotensi::agregat($hasil, $instrumen), 'jk' => $jk, 'progres' => $progres,
            'tahun' => $hasil->last()?->sesi->tahunAjaran->nama, 'sesi_aktif' => $sesi->where('status', StatusSesiPotensi::Aktif)->count(),
        ];
    }

    /** @return array{selesai: int, peserta: int} */
    private static function kemajuan(PotensiSesi $sesi, int $kelasId): array
    {
        $peserta = $sesi->peserta([$kelasId])->pluck('id');

        return ['selesai' => PotensiHasil::query()->withoutGlobalScope('unit')->where('sesi_id', $sesi->id)->whereIn('santri_id', $peserta)->distinct()->count('santri_id'), 'peserta' => $peserta->count()];
    }
}
