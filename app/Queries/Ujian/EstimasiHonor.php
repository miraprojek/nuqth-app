<?php

namespace App\Queries\Ujian;

use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\UjianEvent;
use App\Models\UjianKepanitiaan;
use App\Models\UjianLisanPenguji;
use App\Models\UjianNaskah;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTugasPetugas;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;

/**
 * Estimasi honor bruto & draf RAB event ujian (Tahap 12C-2, D-160), dihitung dari penugasan yang tercatat × tarif
 * di `pengaturan.honor.tarif`. Rupiah integer. Bukan dokumen pembayaran: tanpa pajak, NIK, atau rekening.
 */
final class EstimasiHonor
{
    /** kunci tarif → [label, satuan volume] */
    public const TARIF = [
        'pengawas' => ['Pengawas ruang', 'sesi'],
        'cadangan' => ['Pengawas cadangan', 'sesi'],
        'penguji' => ['Penguji lisan', 'pos-hari'],
        'penyusun' => ['Penyusun naskah', 'naskah'],
        'penelaah' => ['Penelaah naskah', 'naskah'],
        'korektor' => ['Korektor', 'lembar'],
        'panitia' => ['Panitia', 'orang'],
        'petugas' => ['Petugas tugas ujian', 'hari'],
    ];

    /**
     * @return array{baris: list<array{nama: string, rincian: array<string, int>, jumlah: int}>, kategori: array<string, array{label: string, satuan: string, volume: int, tarif: int, jumlah: int}>, rab_lain: list<array{uraian: string, volume: int, satuan: string, harga: int, jumlah: int}>, total_honor: int, total_rab: int, tarif_kosong: list<string>}
     */
    public static function untuk(UjianEvent $event): array
    {
        $tarif = array_map('intval', $event->atur('honor')['tarif'] ?? []);
        $volume = []; // orang → kategori → volume
        $tambah = function (string $orang, string $kategori, int $n = 1) use (&$volume): void {
            $volume[$orang][$kategori] = ($volume[$orang][$kategori] ?? 0) + $n;
        };

        foreach (UjianSesiPengawas::query()->where('ujian_event_id', $event->id)->where('status', 'bertugas')->get(['pegawai_id', 'ujian_ruang_sesi_id']) as $p) {
            $tambah('p'.$p->pegawai_id, $p->ujian_ruang_sesi_id === null ? 'cadangan' : 'pengawas');
        }

        foreach (UjianLisanPenguji::query()->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $event->id))->get(['pegawai_id', 'santri_id']) as $u) {
            $tambah($u->pegawai_id !== null ? 'p'.$u->pegawai_id : 's'.$u->santri_id, 'penguji');
        }

        $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $event->id)->get(['id', 'korektor_id']);

        foreach (UjianNaskah::query()->whereIn('ujian_tulis_jadwal_id', $jadwal->modelKeys())->get(['pembuat_id', 'penelaah_id', 'status']) as $n) {
            if ($n->pembuat_id !== null && $n->status->value !== 'belum') {
                $tambah('p'.$n->pembuat_id, 'penyusun');
            }

            if ($n->penelaah_id !== null && in_array($n->status->value, ['disetujui', 'digandakan'], true)) {
                $tambah('p'.$n->penelaah_id, 'penelaah');
            }
        }

        $lembar = UjianTulisHasil::query()->whereIn('ujian_tulis_jadwal_id', $jadwal->modelKeys())->whereNotNull('nilai')
            ->selectRaw('ujian_tulis_jadwal_id, count(*) as n')->groupBy('ujian_tulis_jadwal_id')->pluck('n', 'ujian_tulis_jadwal_id');

        foreach ($jadwal->whereNotNull('korektor_id') as $j) {
            if (($lembar[$j->id] ?? 0) > 0) {
                $tambah('p'.$j->korektor_id, 'korektor', (int) $lembar[$j->id]);
            }
        }

        foreach (UjianKepanitiaan::query()->where('ujian_event_id', $event->id)->distinct()->pluck('pegawai_id') as $id) {
            $tambah('p'.$id, 'panitia');
        }

        foreach (UjianTugasPetugas::query()->whereHas('tugas', fn ($q) => $q->where('ujian_event_id', $event->id))->get(['pegawai_id', 'santri_id', 'nama_lain', 'tanggal']) as $t) {
            $tambah($t->pegawai_id !== null ? 'p'.$t->pegawai_id : ($t->santri_id !== null ? 's'.$t->santri_id : 'n'.$t->nama_lain), 'petugas');
        }

        $nama = self::nama(array_keys($volume));
        $kategori = [];
        $baris = [];

        foreach ($volume as $orang => $rinci) {
            $jumlah = 0;

            foreach ($rinci as $k => $n) {
                $jumlah += $n * ($tarif[$k] ?? 0);
                $kategori[$k] ??= ['label' => self::TARIF[$k][0], 'satuan' => self::TARIF[$k][1], 'volume' => 0, 'tarif' => $tarif[$k] ?? 0, 'jumlah' => 0];
                $kategori[$k]['volume'] += $n;
                $kategori[$k]['jumlah'] += $n * ($tarif[$k] ?? 0);
            }

            $baris[] = ['nama' => $nama[$orang] ?? '—', 'rincian' => $rinci, 'jumlah' => $jumlah];
        }

        usort($baris, fn (array $a, array $b): int => [$b['jumlah'], $a['nama']] <=> [$a['jumlah'], $b['nama']]);
        $kategori = array_intersect_key(array_replace(array_fill_keys(array_keys(self::TARIF), null), $kategori), $kategori);
        $rab = array_map(fn (array $r): array => [...$r, 'jumlah' => $r['volume'] * $r['harga']], $event->atur('honor')['rab_lain'] ?? []);
        $totalHonor = array_sum(array_column($kategori, 'jumlah'));

        return [
            'baris' => $baris, 'kategori' => $kategori, 'rab_lain' => $rab, 'total_honor' => $totalHonor,
            'total_rab' => $totalHonor + array_sum(array_column($rab, 'jumlah')),
            'tarif_kosong' => array_map(fn (string $k): string => self::TARIF[$k][0], array_keys(array_filter($kategori, fn (array $k): bool => $k['tarif'] === 0))),
        ];
    }

    /**
     * @param  list<string>  $kunci
     * @return array<string, string>
     */
    private static function nama(array $kunci): array
    {
        $pegawai = array_map(fn (string $k): int => (int) substr($k, 1), array_filter($kunci, fn (string $k): bool => $k[0] === 'p'));
        $santri = array_map(fn (string $k): int => (int) substr($k, 1), array_filter($kunci, fn (string $k): bool => $k[0] === 's'));
        $hasil = [];

        foreach (Pegawai::query()->withoutGlobalScopes()->whereIn('id', $pegawai)->with('user:id,name')->get() as $p) {
            $hasil['p'.$p->id] = $p->nama();
        }

        foreach (Santri::query()->withoutGlobalScopes()->whereIn('id', $santri)->get(['id', 'nama']) as $s) {
            $hasil['s'.$s->id] = $s->nama.' (santri)';
        }

        foreach ($kunci as $k) {
            if ($k[0] === 'n') {
                $hasil[$k] = substr($k, 1);
            }
        }

        return $hasil;
    }
}
