<?php

namespace App\Kinerja;

use App\Enums\KategoriMutu;
use App\Mutu\KonteksRapor;
use App\Queries\HariEfektif;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Rapor Kinerja Ustadz (SPEC §6.8, D-107): skor otomatis 0–100 dari empat komponen berbobot.
 *  - Kehadiran (30): (hadir + dinas luar) / hari tercatat di luar sakit/izin/cuti, 30 hari terakhir.
 *  - Jurnal (30): jurnal terisi / sesi terjadwal pada hari efektif 30 hari terakhir (s.d. kemarin).
 *  - Ketepatan nilai (20): mapel semester aktif yang sudah final; dihitung hanya setelah tenggat `nilai.tenggat_input` lewat.
 *  - Supervisi (20): nilai supervisi terakhir yang selesai dalam 12 bulan.
 * Komponen tanpa data dilewati dan bobot sisanya dinormalkan; skor kosong bila tak ada komponen sama sekali.
 */
final class RaporKinerjaUstadz
{
    public const HARI = 30;

    public const BOBOT = ['kehadiran' => 30, 'jurnal' => 30, 'nilai' => 20, 'supervisi' => 20];

    public const LABEL = ['kehadiran' => 'Kehadiran', 'jurnal' => 'Jurnal mengajar', 'nilai' => 'Ketepatan nilai', 'supervisi' => 'Supervisi'];

    public const TTL = 900;

    /**
     * Skor gabungan berbobot dari komponen yang tersedia (aturan murni, diuji unit).
     *
     * @param  array<string, float|null>  $komponen
     */
    public static function gabung(array $komponen): ?int
    {
        $total = 0.0;
        $bobot = 0;
        foreach (self::BOBOT as $k => $w) {
            if (isset($komponen[$k])) {
                $total += max(0.0, min(100.0, (float) $komponen[$k])) * $w;
                $bobot += $w;
            }
        }

        return $bobot === 0 ? null : (int) round($total / $bobot);
    }

    /**
     * Rapor seluruh ustadz aktif dalam cakupan unit (cache 15 menit).
     *
     * @return list<array{pegawai_id: int, nama: string, unit: string|null, komponen: array<string, float|null>, skor: int|null, kategori: string|null, administrasi: int, administrasi_total: int}>
     */
    public function semua(KonteksRapor $konteks): array
    {
        /** @var list<array{pegawai_id: int, nama: string, unit: string|null, komponen: array<string, float|null>, skor: int|null, kategori: string|null, administrasi: int, administrasi_total: int}> */
        return Cache::remember('kinerja-ustadz:'.$konteks->cakupan().':'.$konteks->tanggal->toDateString(), self::TTL, fn (): array => $this->hitung($konteks));
    }

    /**
     * Rapor satu pegawai (tanpa cache, dipakai halaman Kinerja Saya).
     *
     * @return array{pegawai_id: int, nama: string, unit: string|null, komponen: array<string, float|null>, skor: int|null, kategori: string|null, administrasi: int, administrasi_total: int}|null
     */
    public function untuk(int $pegawaiId, ?CarbonImmutable $tanggal = null): ?array
    {
        return $this->hitung(new KonteksRapor($tanggal ?? CarbonImmutable::today(), null), [$pegawaiId])[0] ?? null;
    }

    /**
     * @param  list<int>|null  $hanya
     * @return list<array{pegawai_id: int, nama: string, unit: string|null, komponen: array<string, float|null>, skor: int|null, kategori: string|null, administrasi: int, administrasi_total: int}>
     */
    private function hitung(KonteksRapor $konteks, ?array $hanya = null): array
    {
        $q = DB::table('pegawai as p')->join('users as u', 'u.id', '=', 'p.user_id')->leftJoin('units as un', 'un.id', '=', 'p.unit_id')
            ->whereNull('p.deleted_at')->where('p.is_aktif', true)->where('p.jenis', 'ustadz')
            ->select('p.id', 'u.name as nama', 'un.nama as unit')->orderBy('u.name');
        if ($hanya !== null) {
            $q->whereIn('p.id', $hanya);
        } else {
            $konteks->batasiUnit($q, 'p.unit_id', true);
        }
        $pegawai = $q->get();
        if ($pegawai->isEmpty()) {
            return [];
        }
        $ids = $pegawai->pluck('id')->map(fn ($v): int => (int) $v)->all();

        $sampai = $konteks->tanggal->subDay();
        $dari = $konteks->tanggal->subDays(self::HARI);
        $kehadiran = $this->kehadiran($ids, $dari, $sampai);
        $jurnal = $this->jurnal($ids, $dari, $sampai);
        $nilai = $this->ketepatanNilai($ids, $konteks->tanggal);
        $supervisi = $this->supervisi($ids, $konteks->tanggal);
        $administrasi = $this->administrasi($ids);

        return $pegawai->map(function ($p) use ($kehadiran, $jurnal, $nilai, $supervisi, $administrasi): array {
            $id = (int) $p->id;
            $komponen = ['kehadiran' => $kehadiran[$id] ?? null, 'jurnal' => $jurnal[$id] ?? null, 'nilai' => $nilai[$id] ?? null, 'supervisi' => $supervisi[$id] ?? null];
            $skor = self::gabung($komponen);

            return [
                'pegawai_id' => $id, 'nama' => (string) $p->nama, 'unit' => $p->unit === null ? null : (string) $p->unit,
                'komponen' => $komponen, 'skor' => $skor, 'kategori' => $skor === null ? null : KategoriMutu::dariSkor($skor)->value,
                'administrasi' => (int) ($administrasi[$id] ?? 0), 'administrasi_total' => count(ButirAdministrasi::DAFTAR),
            ];
        })->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, float>
     */
    private function kehadiran(array $ids, CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        return DB::table('absensi_pegawai')->whereNull('deleted_at')->whereIn('pegawai_id', $ids)
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])->whereNotIn('status', ['sakit', 'izin', 'cuti'])
            ->groupBy('pegawai_id')
            ->selectRaw("pegawai_id, count(*) as n, sum(case when status in ('hadir','dinas_luar') then 1 else 0 end) as hadir")
            ->get()->filter(fn ($r): bool => (int) $r->n > 0)
            ->mapWithKeys(fn ($r): array => [(int) $r->pegawai_id => round((int) $r->hadir / (int) $r->n * 100, 1)])->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, float>
     */
    private function jurnal(array $ids, CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $jadwal = DB::table('jadwal as j')->join('mapel_kelas as mk', 'mk.id', '=', 'j.mapel_kelas_id')->join('kelas as k', 'k.id', '=', 'j.kelas_id')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')->where('ta.is_aktif', true)->whereNull('k.deleted_at')
            ->whereIn('mk.pegawai_id', $ids)
            ->groupBy('mk.pegawai_id', 'k.unit_id', 'j.hari')->selectRaw('mk.pegawai_id, k.unit_id, j.hari, count(*) as n')->get();
        if ($jadwal->isEmpty()) {
            return [];
        }

        $hari = app(HariEfektif::class);
        $kemunculan = [];
        foreach ($jadwal->pluck('unit_id')->unique() as $unit) {
            foreach ($hari->daftar($dari, $sampai, (int) $unit) as $tgl) {
                $iso = CarbonImmutable::parse($tgl)->dayOfWeekIso;
                $kemunculan[(int) $unit][$iso] = ($kemunculan[(int) $unit][$iso] ?? 0) + 1;
            }
        }
        $wajib = [];
        foreach ($jadwal as $r) {
            $wajib[(int) $r->pegawai_id] = ($wajib[(int) $r->pegawai_id] ?? 0) + (int) $r->n * ($kemunculan[(int) $r->unit_id][(int) $r->hari] ?? 0);
        }

        $terisi = DB::table('jurnal_mengajar')->whereNull('deleted_at')->whereIn('pegawai_id', $ids)
            ->whereBetween('tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->groupBy('pegawai_id')->selectRaw('pegawai_id, count(*) as n')->pluck('n', 'pegawai_id');

        $hasil = [];
        foreach ($wajib as $id => $n) {
            if ($n > 0) {
                $hasil[$id] = round(min(100.0, (int) ($terisi[$id] ?? 0) / $n * 100), 1);
            }
        }

        return $hasil;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, float>
     */
    private function ketepatanNilai(array $ids, CarbonImmutable $tanggal): array
    {
        $tenggat = (string) pengaturan('nilai.tenggat_input', '');
        if ($tenggat === '' || ! CarbonImmutable::hasFormat($tenggat, 'Y-m-d') || ! $tanggal->gt(CarbonImmutable::createFromFormat('Y-m-d', $tenggat))) {
            return [];
        }

        return DB::table('mapel_kelas as mk')->join('kelas as k', 'k.id', '=', 'mk.kelas_id')->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')
            ->where('ta.is_aktif', true)->whereNull('k.deleted_at')->whereIn('mk.pegawai_id', $ids)
            ->groupBy('mk.pegawai_id')
            ->selectRaw("mk.pegawai_id, count(*) as n, sum(case when exists (select 1 from penilaian p where p.mapel_kelas_id = mk.id and p.tahun_ajaran_id = ta.id and p.semester = ta.semester_aktif and p.status = 'final') then 1 else 0 end) as final")
            ->get()->filter(fn ($r): bool => (int) $r->n > 0)
            ->mapWithKeys(fn ($r): array => [(int) $r->pegawai_id => round((int) $r->final / (int) $r->n * 100, 1)])->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, float>
     */
    private function supervisi(array $ids, CarbonImmutable $tanggal): array
    {
        return DB::table('supervisi')->whereNull('deleted_at')->whereIn('pegawai_id', $ids)->where('status', 'selesai')
            ->where('tanggal', '>=', $tanggal->subYear()->toDateString())->whereNotNull('nilai')
            ->orderBy('tanggal')->orderBy('id')->get(['pegawai_id', 'nilai'])
            ->mapWithKeys(fn ($r): array => [(int) $r->pegawai_id => round((float) $r->nilai, 1)])->all();
    }

    /**
     * Butir checklist administrasi yang sudah diverifikasi pada semester aktif.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function administrasi(array $ids): array
    {
        return DB::table('administrasi_ustadz as a')->join('tahun_ajaran as ta', 'ta.id', '=', 'a.tahun_ajaran_id')
            ->where('ta.is_aktif', true)->whereColumn('a.semester', 'ta.semester_aktif')->where('a.status', 'diverifikasi')
            ->whereIn('a.pegawai_id', $ids)->groupBy('a.pegawai_id')->selectRaw('a.pegawai_id, count(*) as n')
            ->pluck('n', 'a.pegawai_id')->map(fn ($n): int => (int) $n)->all();
    }
}
