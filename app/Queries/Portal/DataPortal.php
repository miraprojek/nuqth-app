<?php

namespace App\Queries\Portal;

use App\Models\Pengumuman;
use App\Models\Santri;
use App\Models\SetoranHafalan;
use App\Models\User;
use App\Queries\Akademik\JadwalGabungan;
use App\Queries\Dasbor\RingkasanSantri;
use App\Queries\Pembinaan\ProgresTahfidz;
use App\Queries\Ujian\UjianSantri;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Komunikasi\TargetPengumuman;
use App\Support\Tahfidz\Mushaf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data halaman Portal Santri & Wali (SPEC §11). Semua kueri dikunci ke SATU santri yang sudah divalidasi
 * KonteksPortal — tidak ada parameter santri dari permintaan yang dipakai langsung di sini.
 * Tidak mengembalikan NIK, catatan kesehatan, isi kasus BK, atau data keluarga lain.
 */
final class DataPortal
{
    public function __construct(
        private readonly RingkasanSantri $ringkasan,
        private readonly ProgresTahfidz $tahfidz,
    ) {}

    /** @return array<string, mixed> */
    public function ringkasan(Santri $santri): array
    {
        $hafalan = $this->tahfidz->daftar(collect([$santri]))[$santri->id] ?? null;

        return [
            ...$this->ringkasan->untuk($santri),
            'juz_penuh' => (int) ($hafalan['juz_penuh'] ?? 0),
            'persen_hafalan' => (float) ($hafalan['persen_total'] ?? 0),
            'status_hafalan' => (string) ($hafalan['status'] ?? 'netral'),
        ];
    }

    /** @return array{harian: Collection<int, \stdClass>, rekap: array<string, int>, izin: Collection<int, \stdClass>} */
    public function kehadiran(Santri $santri): array
    {
        $harian = DB::table('absensi_harian')->whereNull('deleted_at')->where('santri_id', $santri->id)
            ->where('tanggal', '>=', today()->subDays(29)->toDateString())->orderByDesc('tanggal')->get(['tanggal', 'status', 'keterangan']);

        return [
            'harian' => $harian,
            'rekap' => $harian->countBy('status')->map(fn ($n): int => (int) $n)->all(),
            'izin' => DB::table('izin_santri')->whereNull('deleted_at')->where('santri_id', $santri->id)
                ->orderByDesc('mulai')->limit(10)->get(['id', 'nomor', 'jenis', 'keperluan', 'mulai', 'rencana_kembali', 'aktual_kembali', 'status', 'alasan_tolak']),
        ];
    }

    /** @return array<string, mixed> */
    public function hafalan(Santri $santri): array
    {
        $rinci = $this->tahfidz->rinci($santri);
        $daftar = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->with('audio')->where('santri_id', $santri->id)
            ->latest('tanggal')->latest('id')->limit(15)->get();
        $setoran = $daftar->map(fn (SetoranHafalan $s): array => [
            'tanggal' => $s->tanggal->toDateString(),
            'jenis' => $s->jenis->getLabel(),
            'rentang' => Mushaf::labelRentang($s->surah_awal, $s->ayat_awal, $s->surah_akhir, $s->ayat_akhir),
            'surah_arab' => Mushaf::surah($s->surah_awal)['nama_arab'] ?? null,
            'jumlah_ayat' => (int) $s->jumlah_ayat,
            'lulus' => (bool) $s->lulus,
            'predikat' => $s->predikat,
            'catatan' => $s->catatan,
            'audio' => $s->audio === null ? null : ['url' => route('portal.hafalan.audio', $s->id).'?v='.$s->audio->id, 'durasi' => $s->audio->durasi()],
        ])->all();

        return [...$rinci, 'setoran' => $setoran];
    }

    /** @return array{mapel: list<array{nama: string, nama_arab: string|null, rata: float|null, kkm: int|null}>, rapor: Collection<int, \stdClass>} */
    public function nilai(Santri $santri): array
    {
        $mapel = DB::table('nilai as n')
            ->join('tahun_ajaran as ta', 'ta.id', '=', 'n.tahun_ajaran_id')
            ->join('mapel_kelas as mk', 'mk.id', '=', 'n.mapel_kelas_id')
            ->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
            ->where('ta.is_aktif', true)->whereColumn('n.semester', 'ta.semester_aktif')
            ->where('n.santri_id', $santri->id)->whereNull('n.deleted_at')
            ->groupBy('m.id', 'm.nama', 'm.nama_arab', 'm.kkm', 'm.urutan')->orderBy('m.urutan')->orderBy('m.nama')
            ->selectRaw('m.nama, m.nama_arab, m.kkm, AVG(n.angka) as rata')->get()
            ->map(fn ($r): array => ['nama' => (string) $r->nama, 'nama_arab' => $r->nama_arab, 'rata' => $r->rata === null ? null : round((float) $r->rata, 1), 'kkm' => $r->kkm === null ? null : (int) $r->kkm])
            ->values()->all();

        return [
            'mapel' => $mapel,
            // Rapor terbit + ASTS yang sudah diterbitkan (Tahap 12D-1); tipe rombel menentukan dokumen ber-QR yang tersedia.
            'rapor' => DB::table('rapor as r')->join('tahun_ajaran as ta', 'ta.id', '=', 'r.tahun_ajaran_id')->join('kelas as k', 'k.id', '=', 'r.kelas_id')
                ->whereNull('r.deleted_at')->where('r.santri_id', $santri->id)->where(fn ($q) => $q->where('r.status', 'terbit')->orWhereNotNull('r.asts_diterbitkan_pada'))
                ->orderByDesc('ta.nama')->orderByDesc('r.semester')
                ->get(['r.id', 'r.nomor', 'r.semester', 'r.status', 'r.diterbitkan_pada', 'r.asts_diterbitkan_pada', 'ta.nama as tahun_ajaran', 'k.tipe_rombel']),
        ];
    }

    /** @return array<string, mixed> */
    public function keuangan(Santri $santri): array
    {
        $tagihan = DB::table('tagihan as t')->leftJoin('tagihan_jenis as j', 'j.id', '=', 't.tagihan_jenis_id')
            ->whereNull('t.deleted_at')->where('t.santri_id', $santri->id)->whereIn('t.status', ['belum', 'sebagian'])
            ->orderBy('t.jatuh_tempo')->orderBy('t.id')
            ->get(['t.id', 't.nomor', 't.periode', 't.keterangan', 't.jumlah', 't.diskon', 't.terbayar', 't.jatuh_tempo', 't.status', 'j.nama as jenis']);

        return [
            'tagihan' => $tagihan,
            'sisa' => (int) $tagihan->sum(fn ($t): int => (int) $t->jumlah - (int) $t->diskon - (int) $t->terbayar),
            'pembayaran' => DB::table('pembayaran')->where('santri_id', $santri->id)->where('status', 'diterima')
                ->orderByDesc('tanggal')->orderByDesc('id')->limit(10)->get(['nomor', 'tanggal', 'metode', 'jumlah_diterima']),
            'bukti' => DB::table('bukti_transfer')->where('santri_id', $santri->id)
                ->orderByDesc('id')->limit(8)->get(['id', 'tujuan', 'tanggal_transfer', 'jumlah_transfer', 'status', 'alasan_tolak']),
            'topup' => DB::table('topup_request')->where('santri_id', $santri->id)->orderByDesc('id')->limit(5)
                ->get(['nomor', 'jumlah', 'status', 'created_at', 'alasan_tolak']),
            'saldo_koperasi' => SaldoSantri::saldo($santri->id),
            'saldo_tabungan' => DB::table('tabungan_rekening')->where('santri_id', $santri->id)->value('saldo'),
            'kode_unik' => (int) $santri->kode_unik_bayar,
            'rekening' => array_values(array_filter((array) pengaturan('pondok.rekening', []), 'is_array')),
        ];
    }

    /** @return array{jadwal: array<int, list<array<string, mixed>>>, tugas: Collection<int, \stdClass>} */
    public function jadwal(Santri $santri, string $jalur = 'gabungan'): array
    {
        $rombel = JadwalGabungan::rombelSantri($santri);

        return [
            'jalur' => $jalur,
            'duaRombel' => count($rombel) > 1,
            'jadwal' => app(JadwalGabungan::class)->santri($santri, $jalur),
            'ujian' => UjianSantri::untuk($santri),
            'tugas' => DB::table('tugas as t')->join('mapel_kelas as mk', 'mk.id', '=', 't.mapel_kelas_id')->join('mapel as m', 'm.id', '=', 'mk.mapel_id')
                ->whereNull('t.deleted_at')->whereIn('mk.kelas_id', $rombel)->where('t.status', 'terbit')
                ->where('t.tenggat', '>=', now()->subDay())->orderBy('t.tenggat')->limit(10)->get(['t.judul', 't.tenggat', 'm.nama as mapel']),
        ];
    }

    /**
     * Pengumuman tayang yang ditujukan ke pengguna portal ini (wali: target wali + kelas/unit anak; santri: peran).
     *
     * @return Collection<int, Pengumuman>
     */
    public function pengumuman(User $user, ?Santri $santri, int $batas = 10): Collection
    {
        $wali = $user->hasRole('wali_santri');

        return Pengumuman::query()->withoutGlobalScopes()->where('status', 'tayang')
            ->where(fn ($q) => $q->whereNull('tayang_mulai')->orWhere('tayang_mulai', '<=', now()))
            ->where(fn ($q) => $q->whereNull('tayang_selesai')->orWhere('tayang_selesai', '>=', now()))
            ->latest('dikirim_pada')->latest('id')->limit(60)->get()
            ->filter(function (Pengumuman $p) use ($user, $santri, $wali): bool {
                if ($wali && $santri !== null && (bool) ($p->target['wali'] ?? false)) {
                    $kelas = array_map('intval', (array) ($p->target['kelas_ids'] ?? []));
                    $unit = array_map('intval', (array) ($p->target['unit_ids'] ?? []));

                    return ($kelas === [] || array_intersect(AnggotaRombel::kelasIds($santri), $kelas) !== []) && ($unit === [] || in_array((int) $santri->unit_id, $unit, true));
                }

                return TargetPengumuman::untuk($p, $user);
            })->take($batas)->values();
    }

    /** @return Collection<int, \stdClass> */
    public function tiket(User $user): Collection
    {
        return DB::table('tiket')->whereNull('deleted_at')->where('pelapor_id', $user->id)->orderByDesc('id')->limit(10)
            ->get(['nomor', 'judul', 'kategori', 'status', 'created_at']);
    }
}
