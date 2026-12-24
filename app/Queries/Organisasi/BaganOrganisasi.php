<?php

namespace App\Queries\Organisasi;

use App\Models\MasaKhidmat;
use App\Models\StrukturOrganisasi;
use Illuminate\Support\Collection;

/**
 * Bagan satu masa khidmat (D-221): divisi berisi pohon jabatan menurut atasan langsung. Divisi yang memuat jabatan puncak
 * (tanpa atasan) tampil di baris pertama.
 *
 * @phpstan-type Simpul array{id: int, jabatan: string, cakupan: string, pejabat: list<array<string, mixed>>, lapor: string|null, bawahan: list<mixed>}
 * @phpstan-type Kelompok array{divisi: mixed, puncak: bool, simpul: list<Simpul>, terisi: int, formasi: int}
 */
final class BaganOrganisasi
{
    public function __construct(private readonly SusunanPengurus $susunan) {}

    /** @return Collection<int, Kelompok> */
    public function untuk(MasaKhidmat $masa): Collection
    {
        $susunan = $this->susunan->untuk($masa);
        $nama = StrukturOrganisasi::query()->withoutGlobalScope('unit')->whereIn('id', $susunan->pluck('atasan_id')->filter()->unique())->pluck('jabatan', 'id');

        return $susunan->groupBy('divisi_id')->map(function (Collection $baris) use ($nama): array {
            $jabatan = $baris->groupBy('jabatan_id');
            $akar = $jabatan->filter(fn (Collection $b): bool => ! $jabatan->has($b[0]['atasan_id'] ?? 0));

            return [
                'divisi' => $baris[0]['divisi'], 'puncak' => $akar->contains(fn (Collection $b): bool => ! $nama->has($b[0]['atasan_id'] ?? 0)),
                'simpul' => array_values($akar->map(fn (Collection $b): array => $this->simpul($b, $jabatan, $nama))->all()),
                'terisi' => $baris->where('kosong', false)->count(), 'formasi' => $baris->count(),
            ];
        })->sortByDesc('puncak')->values();
    }

    /**
     * @param  Collection<int, non-empty-array<string, mixed>>  $baris
     * @param  Collection<int|string, Collection<int, non-empty-array<string, mixed>>>  $jabatan
     * @param  Collection<int, string>  $nama
     * @return Simpul
     */
    private function simpul(Collection $baris, Collection $jabatan, Collection $nama): array
    {
        $j = $baris[0];

        return [
            'id' => $j['jabatan_id'], 'jabatan' => $j['jabatan'], 'cakupan' => $j['cakupan'], 'pejabat' => array_values($baris->all()),
            'lapor' => $jabatan->has($j['atasan_id'] ?? 0) ? null : $nama->get($j['atasan_id'] ?? 0),
            'bawahan' => array_values($jabatan->filter(fn (Collection $b): bool => $b[0]['atasan_id'] === $j['jabatan_id'])
                ->map(fn (Collection $b): array => $this->simpul($b, $jabatan, $nama))->all()),
        ];
    }
}
