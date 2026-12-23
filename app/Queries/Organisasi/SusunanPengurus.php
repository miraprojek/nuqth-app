<?php

namespace App\Queries\Organisasi;

use App\Enums\StatusPenugasan;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use Illuminate\Support\Collection;

/**
 * Susunan pengurus satu masa khidmat: satu baris per formasi, termasuk posisi kosong (D-221).
 * Satu sumber untuk bagan, Excel, serta lampiran SK dan SPA (12G-2).
 * Kunci baris: no, divisi_id, divisi, jabatan_id, jabatan, cakupan, atasan_id, penugasan_id, pegawai_id, nama, keterangan, kosong, rangkap, utama, nomor_sk.
 */
final class SusunanPengurus
{
    public const KOSONG = 'Belum ditetapkan';

    public const TANPA_DIVISI = 'Tanpa divisi';

    /** @return Collection<int, non-empty-array<string, mixed>> */
    public function untuk(MasaKhidmat $masa): Collection
    {
        $tugas = PenugasanPengurus::query()->withoutGlobalScope('unit')->with(['pegawai.user', 'jabatan'])->where('masa_khidmat_id', $masa->id)
            ->where('status', StatusPenugasan::Aktif->value)->orderBy('id')->get();
        $perJabatan = $tugas->groupBy('struktur_organisasi_id');
        $perPegawai = $tugas->groupBy('pegawai_id');

        return StrukturOrganisasi::query()->withoutGlobalScope('unit')->withTrashed()->with('divisi')->where('unit_id', $masa->unit_id)
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereIn('id', $perJabatan->keys()))->get()
            ->sortBy(fn (StrukturOrganisasi $j): array => [$j->divisi === null ? 1 : 0, $j->divisi?->urutan, $j->divisi_id, $j->urutan, $j->id])
            ->flatMap(function (StrukturOrganisasi $j) use ($perJabatan, $perPegawai): array {
                $isi = $perJabatan->get($j->id, collect());
                $baris = $isi->map(fn (PenugasanPengurus $p): array => self::baris($j, $p, $perPegawai->get($p->pegawai_id, collect())))->all();

                return [...$baris, ...array_fill(0, max(0, $j->formasi - $isi->count()), self::baris($j, null, collect()))];
            })
            ->values()->map(fn (array $b, int $i): array => ['no' => $i + 1, ...$b]);
    }

    /**
     * @param  Collection<int, PenugasanPengurus>  $milik  semua jabatan aktif pegawai itu di masa yang sama
     * @return array<string, mixed>
     */
    private static function baris(StrukturOrganisasi $j, ?PenugasanPengurus $p, Collection $milik): array
    {
        $lain = $milik->where('id', '!=', $p?->id)->map(fn (PenugasanPengurus $x): string => $x->jabatan->jabatan);

        return [
            'divisi_id' => $j->divisi_id, 'divisi' => $j->divisi->nama ?? self::TANPA_DIVISI, 'jabatan_id' => $j->id, 'jabatan' => $j->jabatan, 'cakupan' => $j->cakupan->getLabel(), 'atasan_id' => $j->atasan_id,
            'penugasan_id' => $p?->id, 'pegawai_id' => $p?->pegawai_id, 'nama' => $p?->pegawai->nama() ?? self::KOSONG,
            'keterangan' => match (true) {
                $p === null => 'Menunggu SK susulan',
                $p->keterangan !== null => $p->keterangan,
                ! $p->is_utama => 'Rangkap jabatan',
                $lain->isNotEmpty() => 'Merangkap '.$lain->join(', ', ' dan '),
                default => '—',
            },
            'kosong' => $p === null, 'rangkap' => $lain->isNotEmpty(), 'utama' => (bool) $p?->is_utama, 'nomor_sk' => $p?->nomor_sk,
        ];
    }
}
