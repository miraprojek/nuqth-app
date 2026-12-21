<?php

namespace App\Queries\Cbt;

use App\Models\Kelas;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leger CBT satu rombel: baris santri × kolom jadwal. Jadwal event memakai semua CBT di event yang sama; jadwal mandiri
 * memakai semua CBT mandiri rombel itu pada semester yang sama.
 *
 * @phpstan-type KolomLeger array{id: int, kode: string, mapel: string, judul: string, kkm: int}
 * @phpstan-type BarisLeger array{nis: string, nama: string, nilai: array<int, float|null>, jumlah: float, rata: float|null}
 */
final class LegerCbt
{
    /** @return array{kelas: Kelas, konteks: string, kolom: list<KolomLeger>, baris: list<BarisLeger>} */
    public function untuk(Ujian $acuan, Kelas $kelas): array
    {
        $ujian = Ujian::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('bank_soal_id')
            ->whereHas('peserta', fn (Builder $q) => $q->where('kelas_id', $kelas->id))
            ->when($acuan->ujian_event_id !== null, fn (Builder $q) => $q->where('ujian_event_id', $acuan->ujian_event_id),
                fn (Builder $q) => $q->whereNull('ujian_event_id')->where('tahun_ajaran_id', $acuan->tahun_ajaran_id)->where('semester', $acuan->semester))
            ->with(['mapel' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('mulai')->orderBy('id')->get();

        $baris = UjianPeserta::query()->whereIn('ujian_id', $ujian->modelKeys())->where('kelas_id', $kelas->id)->with('santri')->get()
            ->groupBy('santri_id')->map(function ($milik) use ($ujian): array {
                $nilai = $ujian->mapWithKeys(fn (Ujian $u): array => [$u->id => ($n = $milik->firstWhere('ujian_id', $u->id)?->nilai) === null ? null : (float) $n])->all();
                $ada = array_filter($nilai, fn (?float $n): bool => $n !== null);
                $santri = $milik->firstOrFail()->santri;

                return ['nis' => $santri->nis, 'nama' => $santri->nama, 'nilai' => $nilai, 'jumlah' => round(array_sum($ada), 2), 'rata' => $ada === [] ? null : round(array_sum($ada) / count($ada), 2)];
            })->sortBy('nama');

        return [
            'kelas' => $kelas,
            'konteks' => $acuan->event->nama ?? 'CBT mandiri semester '.$acuan->semester->getLabel(),
            'kolom' => array_values($ujian->map(fn (Ujian $u): array => ['id' => $u->id, 'kode' => $u->mapel->kode, 'mapel' => $u->mapel->nama, 'judul' => $u->judul, 'kkm' => $u->mapel->kkm])->all()),
            'baris' => array_values($baris->all()),
        ];
    }
}
