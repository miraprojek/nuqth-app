<?php

namespace App\Queries\Dasbor;

use App\Accounting\Rupiah;
use App\Agent\Actor;
use App\Agent\ActorContext;
use App\Enums\Lampu;
use App\Enums\SifatSurat;
use App\Enums\StatusSantri;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\Keuangan\PapanKendaliKeuangan;
use App\Filament\Pages\LaporanKehadiranPage;
use App\Filament\Pages\Pembinaan\PresensiAsrama;
use App\Filament\Resources\BuktiTransfer\BuktiTransferResource;
use App\Filament\Resources\CutiPengajuan\CutiPengajuanResource;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource;
use App\Filament\Resources\Persetujuan\PersetujuanResource;
use App\Filament\Resources\SuratMasuk\SuratMasukResource;
use App\Filament\Resources\Survei\SurveiResource;
use App\Filament\Resources\Tiket\TiketResource;
use App\Models\BuktiTransfer;
use App\Models\CutiPengajuan;
use App\Models\IzinSantri;
use App\Models\Kamar;
use App\Models\Kelas;
use App\Models\LaporanKerusakan;
use App\Models\Pegawai;
use App\Models\Persetujuan;
use App\Models\Santri;
use App\Models\SuratMasuk;
use App\Models\Survei;
use App\Models\Tiket;
use App\Models\User;
use App\Queries\SesiMengajar;
use App\Support\Akademik\AnggotaRombel;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Data dasbor "Ringkasan" per pengguna (SPEC §8.1, D-106). Setiap bagian dijaga izin; hasil di-cache 5 menit
 * per pengguna per hari sehingga membuka dasbor berikutnya hanya membaca cache.
 *
 * Dihitung di dalam ActorContext pengguna sehingga cakupan unit/kelas berlaku untuk semua kueri Eloquent;
 * kueri DB::table() dibatasi unit secara eksplisit.
 */
final class RingkasanDasbor
{
    public const TTL = 300;

    /** Ambang warna grafik kehadiran 14 hari (SPEC §8.1). */
    public const HIJAU = 90;

    public const KUNING = 80;

    public const MIN_HARI_GRAFIK = 3;

    public function __construct(
        private readonly KelasDiabsen $kelasDiabsen,
        private readonly SesiMengajar $sesiMengajar,
    ) {}

    /** @return array<string, mixed> */
    public function untuk(User $user): array
    {
        $kunci = 'dasbor:'.$user->id.':'.today()->toDateString();
        $simpan = Cache::get($kunci);

        if (is_array($simpan)) {
            return $simpan;
        }

        $actor = Actor::fromUser($user);
        $data = ActorContext::run($actor, fn (): array => $this->hitung($actor));
        Cache::put($kunci, $data, self::TTL);

        return $data;
    }

    public static function lupakan(User $user): void
    {
        Cache::forget('dasbor:'.$user->id.':'.today()->toDateString());
    }

    /** @return array<string, mixed> */
    private function hitung(Actor $actor): array
    {
        $unit = AksesUnit::ids($actor);
        $pegawai = $actor->userId === null ? null : Pegawai::query()->withoutGlobalScopes()->where('user_id', $actor->userId)->value('id');
        $pegawai = is_numeric($pegawai) ? (int) $pegawai : null;
        $staf = $actor->can('santri.view');

        return [
            'dihitung_pada' => now()->toIso8601String(),
            'kartu' => $this->kartu($actor, $unit, $staf),
            'santri_per_unit' => $staf ? $this->santriPerUnit($unit) : [],
            'grafik' => $staf && $actor->can('absensi.view') ? $this->grafik($unit) : null,
            'antrean' => $this->antrean($actor),
            'survei' => $actor->can('survei.view') || $actor->can('survei.isi') ? $this->survei($actor) : [],
            'ustadz' => $pegawai !== null && $actor->can('absensi.catat_sesi') ? $this->ustadz($pegawai) : null,
            'wali_kelas' => $pegawai !== null && $actor->can('absensi.catat_harian') ? $this->waliKelas($pegawai) : [],
            'musyrif' => $pegawai !== null && $actor->can('asrama.presensi') ? $this->musyrif($pegawai) : [],
            'bendahara' => $actor->can('keuangan.view') ? $this->bendahara($unit) : null,
        ];
    }

    /**
     * Kartu angka utama (admin/mudir/bendahara sesuai izin).
     *
     * @param  list<int>|null  $unit
     * @return list<array{kunci: string, label: string, angka: int|null, nilai: string, ket: string, url: string|null}>
     */
    private function kartu(Actor $actor, ?array $unit, bool $staf): array
    {
        $kartu = [];
        $hariIni = today();

        if ($staf) {
            $aktif = Santri::query()->where('status', StatusSantri::Aktif->value)->count();
            $kartu[] = ['kunci' => 'santri_aktif', 'label' => istilah('santri').' aktif', 'angka' => $aktif, 'nilai' => number_format($aktif, 0, ',', '.'),
                'ket' => 'Seluruh unit yang Anda pegang', 'url' => null];
        }

        if ($staf && $actor->can('absensi.view')) {
            $q = DB::table('absensi_harian')->whereNull('deleted_at')->where('tanggal', $hariIni->toDateString());
            $unit !== null && $q->whereIn('unit_id', $unit);
            $r = $q->selectRaw("count(*) as n, coalesce(sum(case when status in ('hadir','dispensasi') then 1 else 0 end), 0) as hadir")->first();
            $n = (int) ($r->n ?? 0);
            $persen = $n > 0 ? (int) round((int) $r->hadir / $n * 100) : null;
            $kartu[] = ['kunci' => 'kehadiran_hari_ini', 'label' => 'Kehadiran hari ini', 'angka' => $persen, 'nilai' => $persen === null ? '—' : $persen.'%',
                'ket' => $n > 0 ? number_format($n, 0, ',', '.').' '.mb_strtolower(istilah('santri')).' tercatat' : 'Belum ada absensi hari ini',
                'url' => LaporanKehadiranPage::getUrl()];

            $kelas = $this->kelasDiabsen->pada($hariIni);
            $wajib = $kelas['wajib']->count();
            $kartu[] = ['kunci' => 'kelas_diabsen', 'label' => 'Kelas sudah diabsen', 'angka' => $kelas['sudah']->count(),
                'nilai' => $kelas['sudah']->count().' / '.$wajib, 'ket' => $wajib === 0 ? 'Tidak ada kelas wajib absen hari ini' : ($wajib - $kelas['sudah']->count()).' kelas belum',
                'url' => AbsenSaya::getUrl()];
        }

        if ($actor->can('tagihan.view')) {
            $q = DB::table('tagihan')->whereNull('deleted_at')->where('status', '!=', 'batal')
                ->whereBetween('jatuh_tempo', [$hariIni->copy()->startOfMonth()->toDateString(), $hariIni->copy()->endOfMonth()->toDateString()]);
            $unit !== null && $q->whereIn('unit_id', $unit);
            $r = $q->selectRaw("count(*) as n, coalesce(sum(jumlah - diskon), 0) as bersih, coalesce(sum(terbayar), 0) as terbayar, coalesce(sum(case when status = 'lunas' then 1 else 0 end), 0) as lunas")->first();
            $bersih = (int) ($r->bersih ?? 0);
            $persen = $bersih > 0 ? (int) min(100, round((int) $r->terbayar / $bersih * 100)) : null;
            $kartu[] = ['kunci' => 'tagihan_bulan_ini', 'label' => 'Tagihan terbayar bulan ini', 'angka' => $persen, 'nilai' => $persen === null ? '—' : $persen.'%',
                'ket' => $bersih > 0 ? Rupiah::format((int) $r->terbayar).' dari '.Rupiah::format($bersih).' · '.((int) $r->lunas).'/'.((int) $r->n).' lunas' : 'Belum ada tagihan jatuh tempo bulan ini',
                'url' => null];
        }

        return $kartu;
    }

    /**
     * @param  list<int>|null  $unit
     * @return list<array{unit: string, jumlah: int}>
     */
    private function santriPerUnit(?array $unit): array
    {
        $q = DB::table('santri as s')->join('units as u', 'u.id', '=', 's.unit_id')->whereNull('s.deleted_at')->where('s.status', StatusSantri::Aktif->value);
        $unit !== null && $q->whereIn('s.unit_id', $unit);

        return $q->groupBy('u.id', 'u.nama')->orderBy('u.nama')->selectRaw('u.nama as unit, count(*) as jumlah')->get()
            ->map(fn ($r): array => ['unit' => (string) $r->unit, 'jumlah' => (int) $r->jumlah])->all();
    }

    /**
     * Kehadiran 14 hari: tampil setelah ≥ 3 hari ada data. Lampu: hijau ≥ 90, kuning 80–89, merah < 80.
     *
     * @param  list<int>|null  $unit
     * @return array{hari: list<array{tanggal: string, label: string, persen: float|null, lampu: string|null}>, cukup: bool, rata: float|null}
     */
    private function grafik(?array $unit): array
    {
        $akhir = CarbonImmutable::today();
        $awal = $akhir->subDays(13);
        $q = DB::table('absensi_harian')->whereNull('deleted_at')->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()]);
        $unit !== null && $q->whereIn('unit_id', $unit);
        $per = $q->groupBy('tanggal')->selectRaw("tanggal, count(*) as n, sum(case when status in ('hadir','dispensasi') then 1 else 0 end) as hadir")->get()
            ->keyBy(fn ($r): string => substr((string) $r->tanggal, 0, 10));

        $hari = [];
        for ($t = $awal; $t->lte($akhir); $t = $t->addDay()) {
            $r = $per->get($t->toDateString());
            $persen = $r !== null && (int) $r->n > 0 ? round((int) $r->hadir / (int) $r->n * 100, 1) : null;
            $hari[] = ['tanggal' => $t->toDateString(), 'label' => $t->translatedFormat('D j/n'), 'persen' => $persen,
                'lampu' => $persen === null ? null : self::lampuKehadiran($persen)->value];
        }

        $ada = array_values(array_filter(array_column($hari, 'persen'), fn ($p): bool => $p !== null));

        return ['hari' => $hari, 'cukup' => count($ada) >= self::MIN_HARI_GRAFIK, 'rata' => $ada === [] ? null : round(array_sum($ada) / count($ada), 1)];
    }

    public static function lampuKehadiran(float $persen): Lampu
    {
        return match (true) {
            $persen >= self::HIJAU => Lampu::Hijau,
            $persen >= self::KUNING => Lampu::Kuning,
            default => Lampu::Merah,
        };
    }

    /**
     * Antrean kerja: item terbaru dari antrean yang boleh ditangani pengguna (maks. 8).
     *
     * @return list<array{judul: string, ket: string, waktu: string, url: string}>
     */
    private function antrean(Actor $actor): array
    {
        $item = collect();

        if ($actor->can('izin_santri.putuskan')) {
            $url = IzinSantriResource::getUrl();
            IzinSantri::query()->with('santri:id,nama')->where('status', 'diajukan')->latest()->limit(4)->get()
                ->each(fn (IzinSantri $i) => $item->push(['judul' => (string) $i->jenis->getLabel().': '.($i->santri->nama ?? '—'), 'ket' => 'Menunggu persetujuan', 'waktu' => $i->created_at, 'url' => $url]));
        }
        if ($actor->can('pembayaran.verifikasi')) {
            $url = BuktiTransferResource::getUrl();
            BuktiTransfer::query()->with('santri:id,nama')->where('status', 'menunggu')->latest()->limit(4)->get()
                ->each(fn (BuktiTransfer $b) => $item->push(['judul' => 'Bukti transfer '.Rupiah::format($b->jumlah_transfer).' · '.($b->santri->nama ?? '—'), 'ket' => 'Menunggu verifikasi', 'waktu' => $b->created_at, 'url' => $url]));
        }
        if ($actor->can('cuti.setujui')) {
            $url = CutiPengajuanResource::getUrl();
            CutiPengajuan::query()->with('pegawai.user:id,name')->where('status', 'diajukan')->latest()->limit(4)->get()
                ->each(fn (CutiPengajuan $c) => $item->push(['judul' => 'Cuti '.$c->hari.' hari · '.($c->pegawai?->nama() ?? '—'), 'ket' => 'Menunggu keputusan', 'waktu' => $c->created_at, 'url' => $url]));
        }
        if ($actor->can('surat.disposisi')) {
            $url = SuratMasukResource::getUrl();
            SuratMasuk::query()->where('status', 'baru')->latest()->limit(4)->get()
                ->each(fn (SuratMasuk $s) => $item->push(['judul' => $s->sifat === SifatSurat::Rahasia ? 'Surat rahasia '.$s->nomor_agenda : 'Surat: '.$s->perihal, 'ket' => $s->sifat === SifatSurat::Rahasia ? 'Buka agenda untuk membacanya' : 'Dari '.$s->pengirim, 'waktu' => $s->created_at, 'url' => $url]));
        }
        if ($actor->can('tiket.tangani')) {
            $url = TiketResource::getUrl();
            Tiket::query()->where('status', 'baru')->latest()->limit(4)->get()
                ->each(fn (Tiket $t) => $item->push(['judul' => 'Tiket: '.$t->judul, 'ket' => 'Belum dijawab', 'waktu' => $t->created_at, 'url' => $url]));
        }
        if ($actor->can('sarpras.kelola')) {
            $url = LaporanKerusakanResource::getUrl();
            LaporanKerusakan::query()->where('status', 'baru')->latest()->limit(4)->get()
                ->each(fn (LaporanKerusakan $l) => $item->push(['judul' => 'Kerusakan: '.$l->judul, 'ket' => 'Laporan baru', 'waktu' => $l->created_at, 'url' => $url]));
        }
        if ($actor->can('keuangan.persetujuan') || $actor->can('pembatalan.setujui')) {
            $url = PersetujuanResource::getUrl();
            Persetujuan::query()->where('status', 'menunggu')->latest()->limit(4)->get()
                ->each(fn (Persetujuan $p) => $item->push(['judul' => $p->ringkasan, 'ket' => (string) $p->jenis->getLabel(), 'waktu' => $p->created_at, 'url' => $url]));
        }

        return $item->sortByDesc(fn (array $i) => $i['waktu']?->getTimestamp() ?? 0)->take(8)
            ->map(fn (array $i): array => ['judul' => $i['judul'], 'ket' => $i['ket'], 'waktu' => $i['waktu']?->diffForHumans() ?? '', 'url' => $i['url']])
            ->values()->all();
    }

    /** @return list<array{judul: string, respon: int, selesai: string|null, url: string|null}> */
    private function survei(Actor $actor): array
    {
        $url = $actor->can('survei.view') ? SurveiResource::getUrl() : null;

        return Survei::query()->where('status', 'dibuka')->withCount('respon')->latest('id')->limit(4)->get()
            ->map(fn (Survei $s): array => ['judul' => $s->judul, 'respon' => (int) $s->respon_count,
                'selesai' => $s->selesai?->translatedFormat('j M Y'), 'url' => $url])
            ->all();
    }

    /**
     * Dasbor ustadz: sesi mengajar hari ini + status absen/jurnal, nilai yang belum final.
     *
     * @return array{sesi: list<array{jam: string, kelas: string, mapel: string, absen: bool, jurnal: bool, digantikan: bool, pengganti: bool}>, nilai_draf: int}
     */
    private function ustadz(int $pegawai): array
    {
        $sesi = $this->sesiMengajar->untukPegawai($pegawai, today())->map(fn (array $s): array => [
            'jam' => substr((string) $s['jadwal']->jamPelajaran->mulai, 0, 5).'–'.substr((string) $s['jadwal']->jamPelajaran->selesai, 0, 5),
            'kelas' => $s['jadwal']->kelas->nama,
            'mapel' => $s['jadwal']->mapelKelas->mapel->nama ?? '—',
            'absen' => $s['tercatat'] > 0,
            'jurnal' => $s['jurnal'],
            'digantikan' => $s['digantikan'] !== null,
            'pengganti' => $s['pengganti'] !== null,
        ])->values()->all();

        $draf = DB::table('mapel_kelas as mk')->join('kelas as k', 'k.id', '=', 'mk.kelas_id')->join('tahun_ajaran as ta', 'ta.id', '=', 'k.tahun_ajaran_id')
            ->where('mk.pegawai_id', $pegawai)->where('ta.is_aktif', true)->whereNull('k.deleted_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('penilaian as p')->whereColumn('p.mapel_kelas_id', 'mk.id')
                ->whereColumn('p.tahun_ajaran_id', 'ta.id')->whereColumn('p.semester', 'ta.semester_aktif')->where('p.status', 'final'))
            ->count();

        return ['sesi' => $sesi, 'nilai_draf' => $draf];
    }

    /**
     * Dasbor wali kelas: tiap kelas perwalian — absen hari ini, kehadiran 30 hari, santri sering alpa, izin aktif.
     *
     * @return list<array{kelas: string, santri: int, absen_hari_ini: bool, kehadiran_30: float|null, sering_alpa: int, izin_aktif: int}>
     */
    private function waliKelas(int $pegawai): array
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('wali_kelas_id', $pegawai)
            ->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->orderBy('nama')->get(['id', 'nama']);

        if ($kelas->isEmpty()) {
            return [];
        }

        $ids = $kelas->pluck('id')->all();
        $dari = today()->subDays(29)->toDateString();
        $santri = AnggotaRombel::jumlah($ids);
        $hariIni = DB::table('absensi_harian')->whereNull('deleted_at')->where('tanggal', today()->toDateString())->whereIn('kelas_id', $ids)->distinct()->pluck('kelas_id')->flip();
        $hadir = DB::table('absensi_harian')->whereNull('deleted_at')->where('tanggal', '>=', $dari)->whereIn('kelas_id', $ids)->groupBy('kelas_id')
            ->selectRaw("kelas_id, count(*) as n, sum(case when status in ('hadir','dispensasi') then 1 else 0 end) as hadir")->get()->keyBy('kelas_id');
        $alpa = DB::table('absensi_harian')->whereNull('deleted_at')->where('tanggal', '>=', $dari)->whereIn('kelas_id', $ids)->where('status', 'alpa')
            ->groupBy('kelas_id', 'santri_id')->havingRaw('count(*) >= 3')->selectRaw('kelas_id, santri_id')->get()->countBy('kelas_id');
        $izin = collect($ids)->mapWithKeys(fn (int $id): array => [$id => AnggotaRombel::saring(DB::table('izin_santri as i')->join('santri as s', 's.id', '=', 'i.santri_id')
            ->whereNull('i.deleted_at')->where('i.status', 'keluar'), [$id], 's')->count()]);

        return $kelas->map(function (Kelas $k) use ($santri, $hariIni, $hadir, $alpa, $izin): array {
            $h = $hadir->get($k->id);

            return [
                'kelas' => $k->nama,
                'santri' => (int) ($santri[$k->id] ?? 0),
                'absen_hari_ini' => isset($hariIni[$k->id]),
                'kehadiran_30' => $h !== null && (int) $h->n > 0 ? round((int) $h->hadir / (int) $h->n * 100, 1) : null,
                'sering_alpa' => (int) ($alpa[$k->id] ?? 0),
                'izin_aktif' => (int) ($izin[$k->id] ?? 0),
            ];
        })->values()->all();
    }

    /**
     * Dasbor musyrif: kamar binaan — penghuni, presensi malam ini, santri sedang izin keluar.
     *
     * @return list<array{kamar: string, penghuni: int, presensi_malam: bool, presensi_subuh: bool, izin_keluar: int, url: string}>
     */
    private function musyrif(int $pegawai): array
    {
        $kamar = Kamar::query()->where('musyrif_id', $pegawai)->where('is_aktif', true)->orderBy('nama')->get(['id', 'nama']);

        if ($kamar->isEmpty()) {
            return [];
        }

        $ids = $kamar->pluck('id')->all();
        $penghuni = DB::table('santri')->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)->whereIn('kamar_id', $ids)
            ->groupBy('kamar_id')->selectRaw('kamar_id, count(*) as n')->pluck('n', 'kamar_id');
        $presensi = DB::table('presensi_asrama')->whereDate('tanggal', today())->whereIn('kamar_id', $ids)->distinct()->get(['kamar_id', 'sesi'])
            ->map(fn ($r): string => $r->kamar_id.'#'.$r->sesi)->flip();
        $izin = DB::table('izin_santri as i')->join('santri as s', 's.id', '=', 'i.santri_id')->whereNull('i.deleted_at')->where('i.status', 'keluar')
            ->whereIn('s.kamar_id', $ids)->groupBy('s.kamar_id')->selectRaw('s.kamar_id, count(*) as n')->pluck('n', 's.kamar_id');
        $url = PresensiAsrama::getUrl();

        return $kamar->map(fn (Kamar $k): array => [
            'kamar' => $k->nama,
            'penghuni' => (int) ($penghuni[$k->id] ?? 0),
            'presensi_malam' => isset($presensi[$k->id.'#malam']),
            'presensi_subuh' => isset($presensi[$k->id.'#subuh']),
            'izin_keluar' => (int) ($izin[$k->id] ?? 0),
            'url' => $url,
        ])->values()->all();
    }

    /**
     * Dasbor bendahara: penerimaan hari ini & bulan ini, piutang jatuh tempo.
     *
     * @param  list<int>|null  $unit
     * @return array{hari_ini: string, bulan_ini: string, piutang: string, piutang_tagihan: int, url: string}
     */
    private function bendahara(?array $unit): array
    {
        $bayar = fn () => DB::table('pembayaran')->where('status', 'diterima')->when($unit !== null, fn ($q) => $q->whereIn('unit_id', $unit));
        $hariIni = (int) $bayar()->whereDate('tanggal', today())->sum('jumlah');
        $bulanIni = (int) $bayar()->whereBetween('tanggal', [today()->startOfMonth()->toDateString(), today()->toDateString()])->sum('jumlah');
        $piutang = DB::table('tagihan')->whereNull('deleted_at')->whereIn('status', ['belum', 'sebagian'])->whereDate('jatuh_tempo', '<', today())
            ->when($unit !== null, fn ($q) => $q->whereIn('unit_id', $unit))
            ->selectRaw('count(*) as n, coalesce(sum(jumlah - diskon - terbayar), 0) as sisa')->first();

        return [
            'hari_ini' => Rupiah::format($hariIni),
            'bulan_ini' => Rupiah::format($bulanIni),
            'piutang' => Rupiah::format((int) ($piutang->sisa ?? 0)),
            'piutang_tagihan' => (int) ($piutang->n ?? 0),
            'url' => PapanKendaliKeuangan::getUrl(),
        ];
    }
}
