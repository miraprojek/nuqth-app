<?php

namespace App\Queries\Ujian;

use App\Models\UjianEventPeserta;
use App\Models\UjianRuangSesi;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Daftar hadir satu ruang-sesi ujian tulis (Tahap 12C-2, D-149): peserta yang duduk di ruang itu dan punya jadwal pada
 * sesi itu (lewat rombelnya), beserta status kehadirannya. Dipakai Mode Pengawas, Command Center, dan berita acara.
 */
final class RosterRuang
{
    /** @return EloquentCollection<int, UjianTulisJadwal> jadwal pada tanggal & sesi ruang-sesi itu */
    public static function jadwal(UjianRuangSesi $rs): EloquentCollection
    {
        return UjianTulisJadwal::query()->where('ujian_event_id', $rs->ujian_event_id)->whereDate('tanggal', $rs->tanggal)
            ->where('sesi_ke', $rs->sesi_ke)->with('mapel:id,nama')->orderBy('tingkat')->get();
    }

    /** @return array<int, int> kelas_id => jadwal_id untuk sesi itu */
    public static function jadwalPerKelas(UjianRuangSesi $rs): array
    {
        return DB::table('ujian_tulis_jadwal_kelas')->whereIn('ujian_tulis_jadwal_id', self::jadwal($rs)->modelKeys())
            ->pluck('ujian_tulis_jadwal_id', 'kelas_id')->map(fn ($v): int => (int) $v)->all();
    }

    /**
     * @return list<array{id: int, no: string, nama: string, jk: string|null, kelas: string, kursi: int|null, kelayakan: string,
     *     jadwal_id: int, kehadiran: string|null, pada: string|null, cara: string|null, susulan: string|null}>
     */
    public static function peserta(UjianRuangSesi $rs): array
    {
        $peta = self::jadwalPerKelas($rs);

        if ($peta === []) {
            return [];
        }

        $peserta = UjianEventPeserta::query()->where('ujian_event_id', $rs->ujian_event_id)->where('ruang_id', $rs->ruang_id)
            ->whereIn('kelas_id', array_keys($peta))->with(['santri:id,nama,jk', 'kelas:id,nama'])->orderBy('kursi')->orderBy('no_peserta')->get();
        $hasil = UjianTulisHasil::query()->whereIn('ujian_tulis_jadwal_id', array_unique($peta))->whereIn('ujian_event_peserta_id', $peserta->modelKeys())
            ->get()->keyBy(fn (UjianTulisHasil $h): string => $h->ujian_tulis_jadwal_id.'|'.$h->ujian_event_peserta_id);

        return $peserta->map(function (UjianEventPeserta $p) use ($peta, $hasil): array {
            $jadwal = $peta[$p->kelas_id];
            $h = $hasil[$jadwal.'|'.$p->id] ?? null;

            return [
                'id' => $p->id, 'no' => (string) $p->no_peserta, 'nama' => $p->santri->nama, 'jk' => $p->santri->jk->value,
                'kelas' => $p->kelas->nama, 'kursi' => $p->kursi, 'kelayakan' => $p->status_kelayakan->value, 'jadwal_id' => $jadwal,
                'kehadiran' => $h?->kehadiran?->value, 'pada' => $h?->hadir_pada?->format('H.i'), 'cara' => $h?->cara_hadir, 'susulan' => $h?->susulan_status,
            ];
        })->values()->all();
    }

    /** @return array{total: int, hadir: int, terlambat: int, absen: int, belum: int} */
    public static function rekap(UjianRuangSesi $rs): array
    {
        $p = collect(self::peserta($rs));

        return [
            'total' => $p->count(),
            'hadir' => $p->where('kehadiran', 'hadir')->count(),
            'terlambat' => $p->where('kehadiran', 'terlambat')->count(),
            'absen' => $p->whereIn('kehadiran', ['izin', 'sakit', 'alpa'])->count(),
            'belum' => $p->whereNull('kehadiran')->count(),
        ];
    }
}
