<?php

namespace App\Actions\Impor;

use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisImpor;
use App\Enums\JenisKelamin;
use App\Enums\KegiatanAlumni;
use App\Models\Alumni;
use App\Support\Telepon;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Impor alumni lama sejak Angkatan 1, tanpa data santri (Tahap 12D-2, D-185). R1.
 * Duplikat: NIS lama yang sama di unit itu, atau nama + tahun lulus yang sama. Sel berawalan rumus disimpan apa adanya sebagai teks
 * dan dinetralkan SelAman saat diekspor.
 */
final class ImporAlumni extends ImporAction
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Impor data alumni';
    }

    protected function jenis(): JenisImpor
    {
        return JenisImpor::Alumni;
    }

    protected function izinData(): array
    {
        return ['alumni.kelola'];
    }

    protected function periksa(array $baris, int $unitId, Actor $actor): array
    {
        $rows = array_map(function (array $b): array {
            $r = array_map(self::teks(...), Arr::except($b, '_baris'));
            $r['phone'] = Telepon::untukValidasi($r['phone'] ?? null);
            $r['email'] = isset($r['email']) ? mb_strtolower($r['email']) : null;
            $r['kegiatan'] = isset($r['kegiatan']) ? mb_strtolower($r['kegiatan']) : null;
            $r['jenis_kelamin'] = isset($r['jenis_kelamin']) ? mb_strtoupper(mb_substr($r['jenis_kelamin'], 0, 1)) : null;

            return $r;
        }, $baris);
        $tahun = array_values(array_unique(array_filter(array_column($rows, 'angkatan'), is_numeric(...))));
        $ada = [];

        foreach (Alumni::query()->where(fn ($q) => $q->whereIn('angkatan', $tahun)->orWhereIn('no_induk', array_values(array_filter(array_column($rows, 'no_induk')))))->get(['nama', 'angkatan', 'no_induk', 'unit_id']) as $a) {
            $ada[self::kunciNama($a->nama, $a->angkatan)] = true;

            if ($a->no_induk !== null && $a->unit_id === $unitId) {
                $ada[self::kunciInduk($a->no_induk)] = true;
            }
        }

        $batas = 'between:1950,'.((int) date('Y') + 1);
        $aturan = [
            'nama' => ['required', 'string', 'max:150'],
            'angkatan' => ['required', 'integer', $batas],
            'no_induk' => ['nullable', 'string', 'max:30'],
            'jenis_kelamin' => ['nullable', Rule::enum(JenisKelamin::class)],
            'angkatan_ke' => ['nullable', 'integer', 'between:1,200'],
            'nama_angkatan' => ['nullable', 'string', 'max:100'],
            'tahun_masuk' => ['nullable', 'integer', $batas, 'lte:angkatan'],
            'phone' => ['nullable', 'string', 'regex:'.Telepon::POLA],
            'email' => ['nullable', 'email', 'max:191'],
            'kota' => ['nullable', 'string', 'max:100'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'kegiatan' => ['nullable', Rule::enum(KegiatanAlumni::class)],
            'instansi' => ['nullable', 'string', 'max:191'],
        ];
        $lihat = [];
        $laporan = [];

        foreach ($rows as $i => $r) {
            $nomor = (int) ($baris[$i]['_baris'] ?? $i + 2);
            $label = ($r['nama'] ?? '(tanpa nama)').' — '.($r['angkatan'] ?? '?');
            $pesan = $this->validasiBaris($r, $aturan);

            if ($pesan !== []) {
                $laporan[] = self::entri($nomor, self::GALAT, $label, $pesan);

                continue;
            }

            $kunci = array_filter([self::kunciNama((string) $r['nama'], (int) $r['angkatan']), isset($r['no_induk']) ? self::kunciInduk($r['no_induk']) : null]);

            if (array_intersect_key(array_flip($kunci), $ada) !== []) {
                $laporan[] = self::entri($nomor, self::DILEWATI, $label, ['Alumni dengan NIS lama atau nama dan tahun lulus ini sudah tercatat.']);

                continue;
            }

            $sama = array_values(array_intersect_key($lihat, array_flip($kunci)));

            if ($sama !== []) {
                $laporan[] = self::entri($nomor, self::GALAT, $label, ["Sama dengan baris {$sama[0]} di berkas ini."]);

                continue;
            }

            foreach ($kunci as $k) {
                $lihat[$k] = $nomor;
            }

            $laporan[] = self::entri($nomor, self::VALID, $label, [], Arr::only($r, array_keys($aturan)));
        }

        return $laporan;
    }

    protected function simpan(array $data, int $unitId, Actor $actor): array
    {
        return array_map(fn (array $r): int => Alumni::query()->create([...$r, 'unit_id' => $unitId])->id, $data);
    }

    private static function kunciNama(string $nama, int $tahun): string
    {
        return 'n:'.trim((string) preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($nama))).'|'.$tahun;
    }

    private static function kunciInduk(string $no): string
    {
        return 'i:'.mb_strtolower(trim($no));
    }
}
