<?php

namespace App\Queries\Ujian;

use App\Models\UjianEvent;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\TataTulis;
use Illuminate\Support\Carbon;

/**
 * Conflict Radar (Tahap 12C-2, D-150): satu sumber untuk layar jadwal, skor kesiapan, dan penjaga tahap event.
 * Merah = harus diselesaikan sebelum event berlangsung; kuning = peringatan.
 *
 * Merah: SISWA_DOBEL, MAPEL_NON_TULIS, RUANG_BENTROK, PENGAWAS_DOBEL, PENGUJI_DOBEL.
 * Kuning: LEBIH_BATAS_SESI, BERAT_SEHARI, HARI_MINGGU, AWASI_MAPEL_SENDIRI.
 *
 * @phpstan-type Temuan array{kode: string, tingkat: 'merah'|'kuning', pesan: string, jadwal_id: int|null}
 */
final class RadarUjian
{
    public const LABEL = [
        'SISWA_DOBEL' => 'Peserta dobel',
        'MAPEL_NON_TULIS' => 'Mapel tidak diujikan tulis',
        'RUANG_BENTROK' => 'Ruang bentrok',
        'PENGAWAS_DOBEL' => 'Pengawas dobel',
        'PENGUJI_DOBEL' => 'Penguji dobel',
        'LEBIH_BATAS_SESI' => 'Melebihi batas sesi harian',
        'BERAT_SEHARI' => 'Dua mapel berat sehari',
        'HARI_MINGGU' => 'Ujian hari Minggu',
        'AWASI_MAPEL_SENDIRI' => 'Mengawasi mapel sendiri',
    ];

    /** @return list<Temuan> */
    public static function untuk(UjianEvent $event): array
    {
        $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->with(['mapel', 'kelas.kelasModel'])->orderBy('mulai')->get();
        $temuan = [];
        $atur = TataTulis::atur($event);

        $kelasIds = $jadwal->flatMap(fn (UjianTulisJadwal $j) => $j->kelas->pluck('kelas_id'))->unique()->values()->all();
        $tetangga = TataTulis::tetangga($kelasIds);
        $grup = fn (int $k): array => [$k, ...($tetangga[$k] ?? [])];
        $label = fn (UjianTulisJadwal $j): string => "{$j->mapel->nama} tingkat {$j->tingkat} ({$j->mulai->translatedFormat('D d M H.i')})";

        foreach ($jadwal as $j) {
            if ($j->mapel->non_tulis || in_array($j->mapel_id, $atur['mapel_nonaktif'], true)) {
                $temuan[] = self::temuan('MAPEL_NON_TULIS', 'merah', "{$label($j)} bertanda tidak diujikan tulis. Hapus jadwalnya atau ubah pengaturan mapel.", $j->id);
            }

            if ($j->tanggal->isSunday() && ! $event->termasuk_minggu) {
                $temuan[] = self::temuan('HARI_MINGGU', 'kuning', "{$label($j)} jatuh pada hari Minggu, padahal event tidak memakai hari Minggu.", $j->id);
            }
        }

        // Peserta dobel: jadwal event ini vs jadwal event ini, ujian tulis event lain, CBT, dan majelis lisan.
        $lain = TataTulis::kegiatanLain($event, array_values(array_unique(array_merge(...array_map($grup, $kelasIds ?: [0])))));
        $sudah = [];

        foreach ($jadwal as $j) {
            $grupJ = array_unique(array_merge(...array_map($grup, $j->kelas->pluck('kelas_id')->all() ?: [0])));

            foreach ($jadwal as $k) {
                if ($k->id <= $j->id || ! self::beririsan($j->mulai, $j->selesai, $k->mulai, $k->selesai) || array_intersect($grupJ, $k->kelas->pluck('kelas_id')->all()) === []) {
                    continue;
                }

                $temuan[] = self::temuan('SISWA_DOBEL', 'merah', "{$label($j)} bertabrakan dengan {$label($k)} untuk peserta yang sama.", $j->id);
            }

            foreach ($lain as $x) {
                $kunci = "{$j->id}|{$x['label']}|{$x['mulai']}";

                if (! isset($sudah[$kunci]) && in_array($x['kelas_id'], $grupJ, true) && self::beririsan($j->mulai, $j->selesai, $x['mulai'], $x['selesai'])) {
                    $sudah[$kunci] = true;
                    $temuan[] = self::temuan('SISWA_DOBEL', 'merah', "{$label($j)} bertabrakan dengan {$x['label']} ({$x['mulai']->translatedFormat('H.i')}).", $j->id);
                }
            }
        }

        // Beban harian per kelompok peserta (rombel + rombel keduanya).
        $perHari = [];

        foreach ($jadwal as $j) {
            foreach ($j->kelas as $jk) {
                foreach ($grup($jk->kelas_id) as $g) {
                    $perHari[$g][$j->tanggal->toDateString()][$j->id] = $j;
                }
            }
        }

        $dilapor = [];

        foreach ($kelasIds as $kelasId) {
            foreach ($perHari[$kelasId] ?? [] as $tanggal => $daftar) {
                $nama = (string) $jadwal->flatMap->kelas->firstWhere('kelas_id', $kelasId)?->kelasModel->nama;
                $tgl = Carbon::parse($tanggal)->translatedFormat('l, d M');
                $berat = array_filter($daftar, fn (UjianTulisJadwal $j): bool => ($j->mapel->kesukaran?->bobot() ?? 2) >= 3);

                if (count($daftar) > $atur['maks_sesi_hari'] && ! isset($dilapor["sesi|{$kelasId}|{$tanggal}"])) {
                    $dilapor["sesi|{$kelasId}|{$tanggal}"] = true;
                    $temuan[] = self::temuan('LEBIH_BATAS_SESI', 'kuning', "Peserta {$nama} menempuh ".count($daftar)." ujian pada {$tgl} (batas {$atur['maks_sesi_hari']}).", array_key_first($daftar));
                }

                if (count($berat) >= 2 && ! isset($dilapor["berat|{$kelasId}|{$tanggal}"])) {
                    $dilapor["berat|{$kelasId}|{$tanggal}"] = true;
                    $temuan[] = self::temuan('BERAT_SEHARI', 'kuning', "Peserta {$nama} menempuh ".count($berat)." mapel berat pada {$tgl}: ".implode(', ', array_map(fn (UjianTulisJadwal $j): string => $j->mapel->nama, $berat)).'.', array_key_first($berat));
                }
            }
        }

        foreach (PetugasUjian::bentrok($event) as $b) {
            $temuan[] = $b;
        }

        usort($temuan, fn (array $a, array $b): int => [$a['tingkat'] === 'merah' ? 0 : 1, $a['kode']] <=> [$b['tingkat'] === 'merah' ? 0 : 1, $b['kode']]);

        return $temuan;
    }

    /** @param  list<Temuan>  $temuan */
    public static function adaMerah(array $temuan): bool
    {
        return array_filter($temuan, fn (array $t): bool => $t['tingkat'] === 'merah') !== [];
    }

    private static function beririsan(Carbon $a1, Carbon $a2, Carbon $b1, Carbon $b2): bool
    {
        return $a1->lt($b2) && $b1->lt($a2);
    }

    /**
     * @param  'merah'|'kuning'  $tingkat
     * @return Temuan
     */
    public static function temuan(string $kode, string $tingkat, string $pesan, ?int $jadwalId = null): array
    {
        return ['kode' => $kode, 'tingkat' => $tingkat, 'pesan' => $pesan, 'jadwal_id' => $jadwalId];
    }
}
