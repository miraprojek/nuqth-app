<?php

namespace App\Support\Akademik;

use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Models\Mapel;
use App\Models\MapelIntegrasi;
use App\Models\MapelKelas;
use App\Models\Nilai;
use App\Models\Penilaian;
use App\Models\Rapor;
use App\Models\TahunAjaran;
use App\Queries\Akademik\LembarNilai;
use Illuminate\Validation\ValidationException;

/**
 * Inti penulisan sel nilai, dipakai SimpanNilai (grid & impor Excel) dan KirimNilaiUjian.
 * Bukan Action: pemanggilnya yang menangani izin, transaksi, dan audit.
 */
final class PenulisNilai
{
    public function __construct(private readonly LembarNilai $lembar) {}

    /**
     * Pastikan lembar masih boleh diubah: TA belum ditutup, nilai belum final, rapor belum final/terbit.
     */
    public function pastikanTerbuka(MapelKelas $mk, Semester $semester, string $kunci = 'mapel_kelas_id'): void
    {
        $kelas = $mk->kelas()->withoutGlobalScopes()->first();
        $ta = $kelas === null ? null : TahunAjaran::query()->withoutGlobalScopes()->find($kelas->tahun_ajaran_id);

        if ($ta?->isDitutup() === true) {
            throw ValidationException::withMessages([$kunci => 'Tahun ajaran sudah ditutup; nilai tidak bisa diubah.']);
        }

        if ($ta !== null && ($induk = MapelIntegrasi::rujukanNilai([$mk->mapel_id], $ta->nama)[$mk->mapel_id] ?? []) !== []) {
            $nama = Mapel::query()->withoutGlobalScopes()->whereIn('id', $induk)->pluck('nama')->unique()->implode(', ');

            throw ValidationException::withMessages([$kunci => "Nilai mapel ini mengikuti {$nama} di rombel formal, jadi hanya diinput sekali di sana."]);
        }

        $penilaian = Penilaian::query()->where('mapel_kelas_id', $mk->id)->where('semester', $semester->value)->first();

        if ($penilaian?->isFinal() === true) {
            throw ValidationException::withMessages([$kunci => 'Nilai mapel ini sudah final dan terkunci. Minta pembukaan kunci ke bagian kurikulum.']);
        }

        if ($kelas !== null && Rapor::query()->withoutGlobalScopes()->where('kelas_id', $kelas->id)->where('semester', $semester->value)
            ->whereIn('status', [StatusRapor::Final->value, StatusRapor::Terbit->value])->exists()) {
            throw ValidationException::withMessages([$kunci => 'Rapor kelas ini sudah difinalkan; nilai tidak bisa diubah.']);
        }
    }

    /**
     * Tulis sel-sel nilai. Mengembalikan daftar perubahan "santri:komponen" => [lama, baru].
     *
     * @param  list<array{santri_id: int|string, komponen_nilai_id: int|string, angka: float|int|string|null, deskripsi?: string|null}>  $entri
     * @return array<string, array{0: float|null, 1: float|null}>
     */
    public function tulis(MapelKelas $mk, Semester $semester, array $entri): array
    {
        $lembar = $this->lembar->untuk($mk, $semester);
        $komponen = array_column($lembar['komponen'], 'id');
        $santri = array_column($lembar['baris'], 'santri_id');
        $kesalahan = [];

        foreach ($entri as $i => $e) {
            if (! in_array((int) $e['santri_id'], $santri, true)) {
                $kesalahan["entri.{$i}.santri_id"] = 'Santri bukan anggota kelas ini.';
            }

            if (! in_array((int) $e['komponen_nilai_id'], $komponen, true)) {
                $kesalahan["entri.{$i}.komponen_nilai_id"] = 'Komponen tidak berlaku untuk mapel ini.';
            }

            // Skala nilai mutlak 0–100 untuk semua jalur tulis (grid, impor, sinkron ujian) — mis. ASAS 101 ditolak (D-166).
            if ($e['angka'] !== null && $e['angka'] !== '' && (! is_numeric($e['angka']) || (float) $e['angka'] < 0 || (float) $e['angka'] > 100)) {
                $kesalahan["entri.{$i}.angka"] = 'Nilai harus angka 0–100.';
            }
        }

        if ($kesalahan !== []) {
            throw ValidationException::withMessages($kesalahan);
        }

        $ada = Nilai::query()
            ->where('mapel_kelas_id', $mk->id)
            ->where('semester', $semester->value)
            ->get()
            ->keyBy(fn (Nilai $n): string => $n->santri_id.':'.$n->komponen_nilai_id);

        $perubahan = [];

        foreach ($entri as $e) {
            $kunci = (int) $e['santri_id'].':'.(int) $e['komponen_nilai_id'];
            $angka = $e['angka'] === null || $e['angka'] === '' ? null : round((float) $e['angka'], 2);
            /** @var Nilai|null $nilai */
            $nilai = $ada->get($kunci);

            if ($nilai?->dikunci === true) {
                throw ValidationException::withMessages(['entri' => 'Sebagian nilai sudah terkunci.']);
            }

            $lama = $nilai?->angka === null ? null : (float) $nilai->angka;
            $deskripsiBerubah = array_key_exists('deskripsi', $e) && ($e['deskripsi'] ?? null) !== $nilai?->deskripsi;

            if ($lama === $angka && ! $deskripsiBerubah) {
                continue;
            }

            if ($nilai === null) {
                $nilai = new Nilai([
                    'santri_id' => (int) $e['santri_id'],
                    'mapel_kelas_id' => $mk->id,
                    'komponen_nilai_id' => (int) $e['komponen_nilai_id'],
                    'tahun_ajaran_id' => $lembar['tahun_ajaran_id'],
                    'semester' => $semester,
                ]);
            }

            $nilai->angka = $angka === null ? null : number_format($angka, 2, '.', '');

            if (array_key_exists('deskripsi', $e)) {
                $nilai->deskripsi = $e['deskripsi'];
            }

            $nilai->save();
            $ada->put($kunci, $nilai);

            if ($lama !== $angka) {
                $perubahan[$kunci] = [$lama, $angka];
            }
        }

        return $perubahan;
    }
}
