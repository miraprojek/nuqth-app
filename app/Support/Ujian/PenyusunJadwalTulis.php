<?php

namespace App\Support\Ujian;

/**
 * Penyusun jadwal ujian tulis berbobot kesukaran (Tahap 12C-2, D-150). Kelas murni: masukan array, keluaran array,
 * deterministik untuk masukan yang sama.
 *
 * Aturan:
 * - Dua butir (mapel × tingkat) bertentangan bila berbagi rombel, atau rombel keduanya berbagi santri (dua rombel 12B).
 * - Butir diurutkan bobot terbesar, lalu pertentangan terbanyak, lalu kunci.
 * - Mapel berat (bobot 3) ke hari dengan mapel berat paling sedikit bagi peserta yang sama, lalu sesi paling pagi;
 *   mapel lain ke hari dengan total bobot terkecil.
 * - Batas sesi per hari dihitung per kelompok peserta yang bertentangan (mencakup kedua rombel santri).
 * - Slot terblokir (CBT, lisan, event lain) dan butir terkunci tidak pernah digeser.
 * - Bila buntu, dicoba memindahkan satu butir penghalang; sisanya dilaporkan, tidak dipaksakan.
 *
 * @phpstan-type Butir array{kunci: string, bobot: int, rombel: list<int>}
 * @phpstan-type Slot array{tanggal: string, sesi: int}
 */
final class PenyusunJadwalTulis
{
    /** @var array<string, Butir> */
    private array $butir = [];

    /** @var array<string, array<int, true>> kunci → rombel peserta beserta rombel yang berbagi santri dengannya */
    private array $grup = [];

    /** @var array<string, Slot> */
    private array $tempat = [];

    /** @var array<string, true> */
    private array $tetap = [];

    /** @var array<int, array<string, true>> rombel → slot terblokir "tanggal|sesi" */
    private array $blokir = [];

    /**
     * @param  list<Butir>  $butir
     * @param  array<int, list<int>>  $tetangga  rombel → rombel lain yang berbagi santri
     * @param  list<Slot>  $slot  urut hari lalu sesi
     * @param  array<string, Slot>  $terkunci  butir yang tidak boleh digeser
     * @param  array<int, list<string>>  $blokir  rombel → "tanggal|sesi" yang sudah terisi kegiatan lain
     * @return array{tempat: array<string, Slot>, gagal: list<string>}
     */
    public function susun(array $butir, array $tetangga, array $slot, array $terkunci = [], array $blokir = [], int $maksSesiHari = 2): array
    {
        foreach ($butir as $b) {
            $this->butir[$b['kunci']] = $b;
            $grup = [];

            foreach ($b['rombel'] as $r) {
                $grup[$r] = true;

                foreach ($tetangga[$r] ?? [] as $t) {
                    $grup[$t] = true;
                }
            }

            $this->grup[$b['kunci']] = $grup;
        }

        foreach ($blokir as $rombel => $daftar) {
            $this->blokir[$rombel] = array_fill_keys($daftar, true);
        }

        foreach ($terkunci as $kunci => $s) {
            if (isset($this->butir[$kunci])) {
                $this->tempat[$kunci] = $s;
                $this->tetap[$kunci] = true;
            }
        }

        $urut = array_values(array_filter(array_keys($this->butir), fn (string $k): bool => ! isset($this->tetap[$k])));
        $derajat = [];

        foreach ($urut as $k) {
            $derajat[$k] = count(array_filter(array_keys($this->butir), fn (string $l): bool => $l !== $k && $this->bentrok($k, $l)));
        }

        usort($urut, fn (string $a, string $b): int => [$this->butir[$b]['bobot'], $derajat[$b], $a] <=> [$this->butir[$a]['bobot'], $derajat[$a], $b]);

        $hari = array_values(array_unique(array_column($slot, 'tanggal')));
        $indeksHari = array_flip($hari);
        $gagal = [];

        foreach ($urut as $k) {
            $pilihan = $this->terbaik($k, $slot, $indeksHari, $maksSesiHari);

            if ($pilihan !== null) {
                $this->tempat[$k] = $pilihan;

                continue;
            }

            if (! $this->usir($k, $slot, $indeksHari, $maksSesiHari)) {
                $gagal[] = $k;
            }
        }

        $tempat = array_diff_key($this->tempat, $this->tetap);
        ksort($tempat);

        return ['tempat' => $tempat, 'gagal' => $gagal];
    }

    private function bentrok(string $a, string $b): bool
    {
        foreach ($this->butir[$b]['rombel'] as $r) {
            if (isset($this->grup[$a][$r])) {
                return true;
            }
        }

        return false;
    }

    /** @param  Slot  $s */
    private static function kunciSlot(array $s): string
    {
        return $s['tanggal'].'|'.$s['sesi'];
    }

    /**
     * @param  Slot  $s
     */
    private function sah(string $k, array $s, int $maks, ?string $abaikan = null): bool
    {
        $ks = self::kunciSlot($s);

        foreach (array_keys($this->grup[$k]) as $r) {
            if (isset($this->blokir[$r][$ks])) {
                return false;
            }
        }

        $sehari = 0;

        foreach ($this->tempat as $l => $t) {
            if ($l === $k || $l === $abaikan || ! $this->bentrok($k, $l)) {
                continue;
            }

            if (self::kunciSlot($t) === $ks) {
                return false;
            }

            if ($t['tanggal'] === $s['tanggal']) {
                $sehari++;
            }
        }

        return $sehari < $maks;
    }

    /**
     * @param  list<Slot>  $slot
     * @param  array<string, int>  $indeksHari
     * @return Slot|null
     */
    private function terbaik(string $k, array $slot, array $indeksHari, int $maks, ?string $abaikan = null): ?array
    {
        $berat = $this->butir[$k]['bobot'] >= 3;
        $beban = [];
        $jumlahBerat = [];

        foreach ($this->tempat as $l => $t) {
            if ($l !== $k && $l !== $abaikan && $this->bentrok($k, $l)) {
                $beban[$t['tanggal']] = ($beban[$t['tanggal']] ?? 0) + $this->butir[$l]['bobot'];
                $jumlahBerat[$t['tanggal']] = ($jumlahBerat[$t['tanggal']] ?? 0) + ($this->butir[$l]['bobot'] >= 3 ? 1 : 0);
            }
        }

        $terbaik = null;
        $nilaiTerbaik = null;

        foreach ($slot as $s) {
            if (! $this->sah($k, $s, $maks, $abaikan)) {
                continue;
            }

            $h = $indeksHari[$s['tanggal']];
            $nilai = $berat
                ? [$jumlahBerat[$s['tanggal']] ?? 0, $s['sesi'], $beban[$s['tanggal']] ?? 0, $h]
                : [$beban[$s['tanggal']] ?? 0, $jumlahBerat[$s['tanggal']] ?? 0, $h, $s['sesi']];

            if ($nilaiTerbaik === null || $nilai < $nilaiTerbaik) {
                [$terbaik, $nilaiTerbaik] = [$s, $nilai];
            }
        }

        return $terbaik;
    }

    /**
     * Tempatkan $k dengan memindahkan tepat satu butir penghalang (yang tidak terkunci) ke slot sah lain.
     *
     * @param  list<Slot>  $slot
     * @param  array<string, int>  $indeksHari
     */
    private function usir(string $k, array $slot, array $indeksHari, int $maks): bool
    {
        foreach ($slot as $s) {
            $penghalang = array_keys(array_filter($this->tempat, fn (array $t, string $l): bool => self::kunciSlot($t) === self::kunciSlot($s) && $this->bentrok($k, $l), ARRAY_FILTER_USE_BOTH));

            if (count($penghalang) !== 1 || isset($this->tetap[$penghalang[0]])) {
                continue;
            }

            $l = $penghalang[0];

            if (! $this->sah($k, $s, $maks, $l)) {
                continue;
            }

            $asal = $this->tempat[$l];
            unset($this->tempat[$l]);
            $this->tempat[$k] = $s;
            $baru = $this->terbaik($l, $slot, $indeksHari, $maks);

            if ($baru !== null) {
                $this->tempat[$l] = $baru;

                return true;
            }

            unset($this->tempat[$k]);
            $this->tempat[$l] = $asal;
        }

        return false;
    }
}
