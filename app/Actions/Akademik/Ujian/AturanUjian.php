<?php

namespace App\Actions\Akademik\Ujian;

use App\Agent\Actor;
use App\Enums\JenisUjian;
use App\Enums\ModeUjian;
use App\Models\KomponenNilai;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Soal;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use App\Models\UjianKelas;
use App\Models\UjianSoal;
use App\Support\Akademik\AksesNilai;
use App\Support\AksesKelas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Aturan & penyimpanan rincian ujian (kelas peserta + butir soal) untuk BuatUjian/UbahUjian. */
trait AturanUjian
{
    /** @return array<string, mixed> */
    protected function aturanUjian(): array
    {
        return [
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'judul' => ['required', 'string', 'max:150'],
            'jenis' => ['required', Rule::enum(JenisUjian::class)],
            'mode' => ['required', Rule::enum(ModeUjian::class)],
            'durasi_menit' => ['required', 'integer', 'min:5', 'max:300'],
            'mulai' => ['nullable', 'date'],
            'selesai' => ['nullable', 'date', 'after:mulai'],
            'acak_soal' => ['sometimes', 'boolean'],
            'acak_opsi' => ['sometimes', 'boolean'],
            'tampilkan_nilai' => ['sometimes', 'boolean'],
            'komponen_nilai_id' => ['nullable', 'integer', Rule::exists('komponen_nilai', 'id')->whereNull('deleted_at')],
            'kelas_ids' => ['required', 'array', 'min:1', 'max:40'],
            'kelas_ids.*' => ['integer', 'distinct'],
            'soal' => ['sometimes', 'array', 'max:200'],
            'soal.*.soal_id' => ['required', 'integer', 'distinct'],
            'soal.*.bobot' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Validasi silang & hitung kolom turunan (unit, TA, semester). Kembalikan [mapel, daftar mapel_kelas, kolom ujian].
     *
     * @param  array<string, mixed>  $input
     * @return array{0: Mapel, 1: list<MapelKelas>, 2: array<string, mixed>}
     */
    protected function siapkanUjian(Actor $actor, array $input): array
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($input['mapel_id']);
        $daftar = MapelKelas::query()->withoutGlobalScopes()
            ->where('mapel_id', $mapel->id)
            ->whereIn('kelas_id', array_map('intval', $input['kelas_ids']))
            ->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])
            ->get();

        if ($daftar->count() !== count($input['kelas_ids'])) {
            throw ValidationException::withMessages(['kelas_ids' => 'Ada kelas yang tidak mempelajari mapel ini.']);
        }

        if (! AksesNilai::kurikulum($actor)) {
            $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);

            if ($daftar->contains(fn (MapelKelas $mk): bool => $mk->pegawai_id !== $pegawaiId)) {
                throw ValidationException::withMessages(['kelas_ids' => 'Anda hanya bisa membuat ujian untuk kelas yang Anda ampu.']);
            }
        }

        $taIds = $daftar->pluck('kelas.tahun_ajaran_id')->unique();

        if ($taIds->count() !== 1) {
            throw ValidationException::withMessages(['kelas_ids' => 'Semua kelas peserta harus dari tahun ajaran yang sama.']);
        }

        $ta = TahunAjaran::query()->withoutGlobalScopes()->findOrFail($taIds->first());

        if (isset($input['komponen_nilai_id']) && KomponenNilai::query()->withoutGlobalScopes()->whereKey($input['komponen_nilai_id'])->value('unit_id') !== $mapel->unit_id) {
            throw ValidationException::withMessages(['komponen_nilai_id' => 'Komponen nilai milik unit lain.']);
        }

        $soalIds = array_map(fn (array $s): int => (int) $s['soal_id'], (array) ($input['soal'] ?? []));

        if ($soalIds !== [] && Soal::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereNull('bank_soal_id')->whereIn('id', $soalIds)->where('unit_id', $mapel->unit_id)->count() !== count($soalIds)) {
            throw ValidationException::withMessages(['soal' => 'Ada soal yang tidak ditemukan di bank soal unit ini.']);
        }

        return [$mapel, $daftar->values()->all(), [
            'unit_id' => $mapel->unit_id,
            'mapel_id' => $mapel->id,
            'tahun_ajaran_id' => $ta->id,
            'semester' => $ta->semester_aktif,
            'judul' => $input['judul'],
            'jenis' => $input['jenis'],
            'mode' => $input['mode'],
            'durasi_menit' => (int) $input['durasi_menit'],
            'mulai' => $input['mulai'] ?? null,
            'selesai' => $input['selesai'] ?? null,
            'acak_soal' => (bool) ($input['acak_soal'] ?? true),
            'acak_opsi' => (bool) ($input['acak_opsi'] ?? true),
            'tampilkan_nilai' => (bool) ($input['tampilkan_nilai'] ?? false),
            'komponen_nilai_id' => $input['komponen_nilai_id'] ?? null,
        ]];
    }

    /**
     * @param  list<MapelKelas>  $daftar
     * @param  list<array{soal_id: int|string, bobot?: int|string}>  $soal
     */
    protected function simpanRincian(Ujian $ujian, array $daftar, array $soal): void
    {
        UjianKelas::query()->where('ujian_id', $ujian->id)->delete();
        UjianSoal::query()->where('ujian_id', $ujian->id)->delete();

        foreach ($daftar as $mk) {
            UjianKelas::query()->create(['ujian_id' => $ujian->id, 'kelas_id' => $mk->kelas_id, 'mapel_kelas_id' => $mk->id]);
        }

        foreach ($soal as $i => $s) {
            UjianSoal::query()->create(['ujian_id' => $ujian->id, 'soal_id' => (int) $s['soal_id'], 'urutan' => $i + 1, 'bobot' => (int) ($s['bobot'] ?? 1)]);
        }
    }
}
