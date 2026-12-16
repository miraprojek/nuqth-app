<?php

namespace App\Queries\Dasbor;

use App\Models\Santri;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan satu santri untuk portal Santri & Wali (dipakai penuh di Fase 10; SPEC §8.1 dasbor santri/wali).
 * Hanya angka ringkas — tidak ada NIK, catatan kesehatan, atau isi kasus BK.
 */
final class RingkasanSantri
{
    /**
     * @return array{santri_id: int, nama: string, kelas: string|null, kehadiran_30: float|null, alpa_30: int, tagihan_belum: int, sisa_tagihan: int,
     *     nilai_rata: float|null, poin_pelanggaran: int, izin_aktif: bool, kebiasaan_7: float|null}
     */
    public function untuk(Santri $santri): array
    {
        $dari = today()->subDays(29)->toDateString();

        $absen = DB::table('absensi_harian')->whereNull('deleted_at')->where('santri_id', $santri->id)->where('tanggal', '>=', $dari)
            ->selectRaw("count(*) as n, coalesce(sum(case when status in ('hadir','dispensasi') then 1 else 0 end), 0) as hadir, coalesce(sum(case when status = 'alpa' then 1 else 0 end), 0) as alpa")->first();
        $tagihan = DB::table('tagihan')->whereNull('deleted_at')->where('santri_id', $santri->id)->whereIn('status', ['belum', 'sebagian'])
            ->selectRaw('count(*) as n, coalesce(sum(jumlah - diskon - terbayar), 0) as sisa')->first();
        $nilai = DB::table('nilai as n')->join('tahun_ajaran as ta', 'ta.id', '=', 'n.tahun_ajaran_id')->where('ta.is_aktif', true)
            ->whereColumn('n.semester', 'ta.semester_aktif')->where('n.santri_id', $santri->id)->whereNull('n.deleted_at')->avg('n.angka');
        $poin = (int) DB::table('pelanggaran')->whereNull('deleted_at')->where('status', 'tercatat')->where('santri_id', $santri->id)
            ->where('waktu', '>=', today()->subDays(29))->sum('poin');
        $kebiasaan = DB::table('kebiasaan_harian')->where('santri_id', $santri->id)->where('tanggal', '>=', today()->subDays(6)->toDateString())->avg('skor');

        return [
            'santri_id' => $santri->id,
            'nama' => $santri->nama,
            'kelas' => DB::table('kelas')->where('id', $santri->kelas_id)->value('nama'),
            'kehadiran_30' => (int) ($absen->n ?? 0) > 0 ? round((int) $absen->hadir / (int) $absen->n * 100, 1) : null,
            'alpa_30' => (int) ($absen->alpa ?? 0),
            'tagihan_belum' => (int) ($tagihan->n ?? 0),
            'sisa_tagihan' => (int) ($tagihan->sisa ?? 0),
            'nilai_rata' => $nilai === null ? null : round((float) $nilai, 1),
            'poin_pelanggaran' => $poin,
            'izin_aktif' => DB::table('izin_santri')->whereNull('deleted_at')->where('santri_id', $santri->id)->where('status', 'keluar')->exists(),
            'kebiasaan_7' => $kebiasaan === null ? null : round((float) $kebiasaan, 1),
        ];
    }

    /**
     * Santri milik akun santri ini (portal Santri).
     *
     * @return array<string, mixed>|null
     */
    public function untukAkunSantri(User $user): ?array
    {
        $santri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $user->id)->first();

        return $santri === null ? null : $this->untuk($santri);
    }

    /**
     * Semua anak yang terhubung dengan akun wali ini (portal Wali).
     *
     * @return list<array<string, mixed>>
     */
    public function untukAkunWali(User $user): array
    {
        $ids = DB::table('santri_wali as sw')->join('wali as w', 'w.id', '=', 'sw.wali_id')->where('w.user_id', $user->id)->pluck('sw.santri_id');

        return Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereIn('id', $ids)->orderBy('nama')->get()
            ->map(fn (Santri $s): array => $this->untuk($s))->values()->all();
    }
}
