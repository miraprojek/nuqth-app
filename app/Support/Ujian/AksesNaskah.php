<?php

namespace App\Support\Ujian;

use App\Agent\Actor;
use App\Models\UjianNaskah;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTulisJadwal;
use Illuminate\Support\Facades\DB;

/**
 * Siapa boleh menyentuh naskah soal (Tahap 12C-2, D-153). Penyusun hanya untuk mapel yang ia ampu di rombel jadwal
 * itu (atau naskah yang ia buat); penelaah & bagian penggandaan untuk semua naskah event yang boleh ia lihat.
 */
final class AksesNaskah
{
    public static function pegawaiId(Actor $actor): ?int
    {
        return $actor->user()?->pegawai?->id;
    }

    public static function bolehSusun(Actor $actor, UjianTulisJadwal $jadwal): bool
    {
        if ($actor->isSystem() || $actor->can('ujian_naskah.telaah') || $actor->can('ujian_event.kelola')) {
            return true;
        }

        $pegawai = self::pegawaiId($actor);

        return $pegawai !== null && $actor->can('ujian_naskah.susun') && (
            UjianNaskah::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->where('pembuat_id', $pegawai)->exists()
            || DB::table('ujian_tulis_jadwal_kelas as jk')->join('mapel_kelas as mk', 'mk.id', '=', 'jk.mapel_kelas_id')
                ->where('jk.ujian_tulis_jadwal_id', $jadwal->id)->where('mk.pegawai_id', $pegawai)->exists()
        );
    }

    public static function bolehUnduh(Actor $actor, UjianNaskah $naskah): bool
    {
        return $actor->can('ujian_naskah.telaah') || $actor->can('ujian_naskah.gandakan') || self::bolehSusun($actor, $naskah->jadwal);
    }

    /** Pencatat amplop: panitia, bagian penggandaan, atau pengawas yang ditugaskan di ruang-sesi amplop itu. */
    public static function bolehAmplop(Actor $actor, int $ruangSesiId): bool
    {
        return $actor->can('ujian_naskah.gandakan') || self::bolehAwasi($actor, $ruangSesiId);
    }

    /** Pencatat hari-H ruang (presensi, berita acara, insiden): panitia atau pengawas yang bertugas di ruang-sesi itu. */
    public static function bolehAwasi(Actor $actor, int $ruangSesiId): bool
    {
        if ($actor->isSystem() || $actor->can('ujian_event.kelola')) {
            return true;
        }

        $pegawai = self::pegawaiId($actor);

        return $pegawai !== null && UjianSesiPengawas::query()->where('ujian_ruang_sesi_id', $ruangSesiId)->where('pegawai_id', $pegawai)->where('status', 'bertugas')->exists();
    }
}
