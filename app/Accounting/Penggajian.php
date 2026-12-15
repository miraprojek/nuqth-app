<?php

namespace App\Accounting;

use App\Accounting\PostingRules\GajiDibayar;
use App\Accounting\PostingRules\GajiTerposting;
use App\Enums\JenisPegawai;
use App\Enums\StatusDokumen;
use App\Models\BuktiPotong;
use App\Models\GajiKomponen;
use App\Models\GajiPegawai;
use App\Models\GajiPeriode;
use App\Models\GajiSlip;
use App\Models\GajiSlipItem;
use App\Models\HonorTarif;
use App\Models\Pegawai;
use App\Models\PinjamanAngsuran;
use App\Models\PinjamanPegawai;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penggajian bulanan (SPEC §6.10, D-084):
 *
 * - Honor mengajar = jumlah sesi jurnal_mengajar yang benar-benar diajar pegawai pada bulan itu × tarif per jam
 *   (tarif khusus pegawai > tarif status kepegawaian & unit > tarif status > tarif unit > tarif umum, berlaku terbaru).
 * - Komponen tetap, per hadir (hadir/dinas luar di absensi_pegawai) dan persen (basis poin dari bruto).
 * - Potongan termasuk cicilan pinjaman pegawai (min(cicilan, sisa), tidak membuat neto negatif).
 * - Posting: D Beban gaji (per akun) / K Utang Gaji (neto) + K akun potongan; bukti potong PPh 21 dibuat dari
 *   komponen berkode PPH21. Bayar: D Utang Gaji / K Kas-Bank.
 */
final class Penggajian
{
    public const KODE_HONOR = 'HONOR';

    public const KODE_PINJAMAN = 'PINJAMAN';

    public const KODE_PPH21 = 'PPH21';

    public function __construct(private readonly JurnalPoster $poster) {}

    /**
     * Hitung (ulang) draf penggajian satu bulan & unit (null = pegawai yayasan tanpa unit).
     *
     * @throws ValidationException
     */
    public function hitung(int $tahun, int $bulan, ?int $unitId): GajiPeriode
    {
        $periode = GajiPeriode::query()->withoutGlobalScopes()
            ->where('tahun', $tahun)->where('bulan', $bulan)->where('unit_id', $unitId)
            ->whereNotIn('status', [StatusDokumen::Batal->value, StatusDokumen::Ditolak->value])
            ->lockForUpdate()->first();

        if ($periode !== null && $periode->status !== StatusDokumen::Draf) {
            throw ValidationException::withMessages(['bulan' => "Penggajian {$periode->nomor} sudah {$periode->status->getLabel()}; tidak bisa dihitung ulang."]);
        }

        $periode ??= GajiPeriode::query()->create([
            'nomor' => Penomoran::berikut('gaji_periode', sprintf('GJ-%04d%02d-', $tahun, $bulan), 3),
            'tahun' => $tahun, 'bulan' => $bulan, 'unit_id' => $unitId, 'status' => StatusDokumen::Draf,
        ]);

        foreach (GajiSlip::query()->where('gaji_periode_id', $periode->id)->get() as $lama) {
            $lama->item()->delete();
            $lama->delete();
        }

        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhir = $awal->copy()->endOfMonth();
        $peta = PetaAkun::muat();
        $pegawaiIds = $this->pegawaiPeriode($unitId, $awal, $akhir);
        $totBruto = $totPotongan = 0;
        $jumlah = 0;

        foreach (Pegawai::query()->withoutGlobalScopes()->with('user')->whereIn('id', $pegawaiIds)->get()->sortBy(fn (Pegawai $p): string => $p->nama()) as $pegawai) {
            $slip = $this->hitungSlip($periode, $pegawai, $awal, $akhir, $peta);

            if ($slip === null) {
                continue;
            }

            $jumlah++;
            $totBruto += $slip->bruto;
            $totPotongan += $slip->potongan;
        }

        $periode->forceFill([
            'jumlah_pegawai' => $jumlah, 'total_bruto' => $totBruto, 'total_potongan' => $totPotongan, 'total_neto' => $totBruto - $totPotongan,
        ])->save();

        return $periode;
    }

    /**
     * Posting draf (status draf atau menunggu persetujuan) ke buku besar.
     *
     * @throws ValidationException
     */
    public function posting(GajiPeriode $periode, string $tanggal): GajiPeriode
    {
        if (! in_array($periode->status, [StatusDokumen::Draf, StatusDokumen::MenungguPersetujuan], true)) {
            throw ValidationException::withMessages(['id' => "Penggajian {$periode->nomor} sudah {$periode->status->getLabel()}."]);
        }

        if ($periode->total_bruto <= 0) {
            throw ValidationException::withMessages(['id' => 'Tidak ada gaji untuk diposting.']);
        }

        $beban = [];
        $potongan = [];
        $items = GajiSlipItem::query()->whereIn('gaji_slip_id', GajiSlip::query()->where('gaji_periode_id', $periode->id)->select('id'))->get();

        foreach ($items as $item) {
            if ($item->jenis === 'pendapatan') {
                $beban[$item->akun_id] = ($beban[$item->akun_id] ?? 0) + $item->jumlah;
            } else {
                $potongan[$item->akun_id] = ($potongan[$item->akun_id] ?? 0) + $item->jumlah;
            }
        }

        $label = Carbon::create($periode->tahun, $periode->bulan, 1)->translatedFormat('F Y');
        $jurnal = $this->poster->posting(GajiTerposting::entri(PetaAkun::muat(), $tanggal, $periode->unit_id, $beban, $potongan,
            "Gaji & honor {$label} ({$periode->nomor})", $periode->id));

        foreach ($items->where('kode', self::KODE_PINJAMAN) as $item) {
            $pinjaman = PinjamanPegawai::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $item->pinjaman_pegawai_id);
            PinjamanAngsuran::query()->create([
                'pinjaman_pegawai_id' => $pinjaman->id, 'tanggal' => $tanggal, 'jumlah' => $item->jumlah, 'sumber' => 'gaji',
                'gaji_slip_id' => $item->gaji_slip_id, 'status' => 'aktif', 'jurnal_id' => $jurnal->id,
            ]);
            $terbayar = $pinjaman->terbayar + $item->jumlah;
            $pinjaman->forceFill(['terbayar' => $terbayar, 'status' => $terbayar >= $pinjaman->jumlah ? StatusDokumen::Lunas : StatusDokumen::Aktif])->save();
        }

        foreach ($items->where('kode', self::KODE_PPH21) as $item) {
            $slip = GajiSlip::query()->with('pegawai')->findOrFail($item->gaji_slip_id);
            BuktiPotong::query()->create([
                'nomor' => Penomoran::berikut('bukti_potong', sprintf('BP21-%04d%02d-', $periode->tahun, $periode->bulan)),
                'jenis' => 'pph21', 'tahun' => $periode->tahun, 'bulan' => $periode->bulan, 'penerima_type' => 'pegawai',
                'penerima_id' => $slip->pegawai_id, 'nama_penerima' => (string) $slip->pegawai?->nama(), 'npwp' => null,
                'bruto' => $slip->bruto, 'tarif_bp' => (int) $item->tarif, 'pph' => $item->jumlah,
                'sumber_type' => 'gaji_slip', 'sumber_id' => $slip->id, 'status' => StatusDokumen::Terutang,
            ]);
        }

        $periode->forceFill(['status' => StatusDokumen::Diposting, 'tanggal_posting' => $tanggal, 'jurnal_id' => $jurnal->id])->save();

        return $periode;
    }

    /**
     * Bayar neto gaji (transfer massal / tunai) dari satu akun kas/bank.
     *
     * @throws ValidationException
     */
    public function bayar(GajiPeriode $periode, string $tanggal, int $akunKasId): GajiPeriode
    {
        if ($periode->status !== StatusDokumen::Diposting) {
            throw ValidationException::withMessages(['id' => 'Hanya penggajian berstatus diposting yang dapat dibayar.']);
        }

        $jurnal = $this->poster->posting(GajiDibayar::entri(PetaAkun::muat(), $tanggal, $periode->unit_id, $akunKasId, $periode->total_neto,
            "Pembayaran gaji {$periode->nomor}", $periode->id));
        $periode->forceFill(['status' => StatusDokumen::Dibayar, 'tanggal_bayar' => $tanggal, 'akun_kas_id' => $akunKasId, 'jurnal_bayar_id' => $jurnal->id])->save();

        return $periode;
    }

    /**
     * Tarif honor per jam yang berlaku untuk pegawai pada tanggal tertentu.
     */
    public static function tarifHonor(Pegawai $pegawai, string $tanggal): int
    {
        $status = $pegawai->status_kepegawaian->value;

        $kandidat = HonorTarif::query()->withoutGlobalScopes()->whereDate('berlaku_mulai', '<=', $tanggal)
            ->where(fn ($q) => $q->whereNull('pegawai_id')->orWhere('pegawai_id', $pegawai->id))
            ->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $pegawai->unit_id))
            ->where(fn ($q) => $q->whereNull('status_kepegawaian')->orWhere('status_kepegawaian', $status))
            ->get();

        $terbaik = $kandidat->sortByDesc(fn (HonorTarif $t): string => sprintf('%d%d%d|%s',
            $t->pegawai_id !== null ? 1 : 0, $t->status_kepegawaian !== null ? 1 : 0, $t->unit_id !== null ? 1 : 0, $t->berlaku_mulai->format('Ymd'),
        ))->first();

        return (int) ($terbaik->tarif_per_jam ?? 0);
    }

    /**
     * @return list<int>
     */
    private function pegawaiPeriode(?int $unitId, Carbon $awal, Carbon $akhir): array
    {
        $dasar = Pegawai::query()->withoutGlobalScopes()->where('is_aktif', true)
            ->when($unitId === null, fn ($q) => $q->whereNull('unit_id'), fn ($q) => $q->where('unit_id', $unitId));

        $berKomponen = (clone $dasar)->whereIn('id', GajiPegawai::query()->select('pegawai_id'))->pluck('id');
        $mengajar = (clone $dasar)->whereIn('id', DB::table('jurnal_mengajar')->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
            ->whereNotNull('pegawai_id')->select('pegawai_id'))->pluck('id');

        /** @var list<int> */
        return $berKomponen->merge($mengajar)->unique()->map(fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * @throws ValidationException
     */
    private function hitungSlip(GajiPeriode $periode, Pegawai $pegawai, Carbon $awal, Carbon $akhir, PetaAkun $peta): ?GajiSlip
    {
        $akunBeban = $pegawai->jenis === JenisPegawai::Ustadz ? $peta->id(PetaAkun::BEBAN_GAJI_PENGAJAR) : $peta->id(PetaAkun::BEBAN_GAJI_TENDIK);
        $dari = $awal->toDateString();
        $sampai = $akhir->toDateString();

        $jam = (int) DB::table('jurnal_mengajar')->where('pegawai_id', $pegawai->id)->whereBetween('tanggal', [$dari, $sampai])->count();
        $hadir = (int) DB::table('absensi_pegawai')->where('pegawai_id', $pegawai->id)->whereBetween('tanggal', [$dari, $sampai])
            ->whereIn('status', ['hadir', 'dinas_luar'])->count();
        $tarif = $jam > 0 ? self::tarifHonor($pegawai, $sampai) : 0;

        $komponen = GajiPegawai::query()->with('komponen')->where('pegawai_id', $pegawai->id)->get()
            ->filter(fn (GajiPegawai $g): bool => $g->komponen !== null && $g->komponen->is_aktif)
            ->sortBy(fn (GajiPegawai $g): int => $g->komponen->urutan);

        $item = [];
        $urut = 0;

        if ($jam > 0 && $tarif > 0) {
            $item[] = ['gaji_komponen_id' => null, 'kode' => self::KODE_HONOR, 'nama' => 'Honor mengajar', 'jenis' => 'pendapatan',
                'qty' => $jam, 'tarif' => $tarif, 'jumlah' => $jam * $tarif, 'akun_id' => $peta->id(PetaAkun::BEBAN_GAJI_PENGAJAR), 'urutan' => $urut++];
        }

        $persenPendapatan = [];

        foreach ($komponen->filter(fn (GajiPegawai $g): bool => $g->komponen->jenis === 'pendapatan') as $g) {
            $k = $g->komponen;

            if ($k->hitung === 'persen') {
                $persenPendapatan[] = $g;

                continue;
            }

            $qty = $k->hitung === 'per_hadir' ? $hadir : 1;
            $jml = $qty * $g->nominal;

            if ($jml > 0) {
                $item[] = ['gaji_komponen_id' => $k->id, 'kode' => $k->kode, 'nama' => $k->nama, 'jenis' => 'pendapatan', 'qty' => $qty,
                    'tarif' => $g->nominal, 'jumlah' => $jml, 'akun_id' => $k->akun_id ?? $akunBeban, 'urutan' => $urut++];
            }
        }

        $dasar = array_sum(array_column($item, 'jumlah'));

        foreach ($persenPendapatan as $g) {
            $jml = intdiv($dasar * $g->nominal + 5000, 10000);

            if ($jml > 0) {
                $item[] = ['gaji_komponen_id' => $g->komponen->id, 'kode' => $g->komponen->kode, 'nama' => $g->komponen->nama, 'jenis' => 'pendapatan',
                    'qty' => 1, 'tarif' => $g->nominal, 'jumlah' => $jml, 'akun_id' => $g->komponen->akun_id ?? $akunBeban, 'urutan' => $urut++];
            }
        }

        $bruto = array_sum(array_column($item, 'jumlah'));

        if ($bruto <= 0) {
            return null;
        }

        $potongan = 0;

        foreach ($komponen->filter(fn (GajiPegawai $g): bool => $g->komponen->jenis === 'potongan') as $g) {
            $k = $g->komponen;
            $jml = match ($k->hitung) {
                'persen' => intdiv($bruto * $g->nominal + 5000, 10000),
                'per_hadir' => $hadir * $g->nominal,
                default => $g->nominal,
            };

            if ($jml <= 0) {
                continue;
            }

            $akun = $k->akun_id ?? ($k->kode === self::KODE_PPH21 ? $peta->id(PetaAkun::UTANG_PAJAK) : null);

            if ($akun === null) {
                throw ValidationException::withMessages(['komponen' => "Komponen potongan {$k->nama} belum punya akun."]);
            }

            $item[] = ['gaji_komponen_id' => $k->id, 'kode' => $k->kode, 'nama' => $k->nama, 'jenis' => 'potongan', 'qty' => 1,
                'tarif' => $g->nominal, 'jumlah' => $jml, 'akun_id' => $akun, 'urutan' => $urut++];
            $potongan += $jml;
        }

        if ($potongan > $bruto) {
            throw ValidationException::withMessages(['komponen' => "Potongan {$pegawai->nama()} melebihi pendapatan."]);
        }

        $pinjaman = PinjamanPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $pegawai->id)
            ->where('status', StatusDokumen::Aktif->value)->orderBy('tanggal')->orderBy('id')->get();

        foreach ($pinjaman as $p) {
            $jml = min($p->cicilan, $p->sisa(), $bruto - $potongan);

            if ($jml <= 0) {
                continue;
            }

            $item[] = ['gaji_komponen_id' => null, 'kode' => self::KODE_PINJAMAN, 'nama' => "Cicilan pinjaman {$p->nomor}", 'jenis' => 'potongan',
                'qty' => 1, 'tarif' => $jml, 'jumlah' => $jml, 'akun_id' => $peta->id(PetaAkun::PIUTANG_PEGAWAI), 'pinjaman_pegawai_id' => $p->id, 'urutan' => $urut++];
            $potongan += $jml;
        }

        $slip = GajiSlip::query()->create([
            'nomor' => $periode->nomor.'-'.str_pad((string) $pegawai->id, 4, '0', STR_PAD_LEFT),
            'gaji_periode_id' => $periode->id, 'pegawai_id' => $pegawai->id, 'jam_mengajar' => $jam, 'hari_hadir' => $hadir,
            'tarif_per_jam' => $tarif, 'bruto' => $bruto, 'potongan' => $potongan, 'neto' => $bruto - $potongan,
        ]);

        foreach ($item as $baris) {
            GajiSlipItem::query()->create($baris + ['gaji_slip_id' => $slip->id]);
        }

        return $slip;
    }

    /** Komponen potongan PPh 21 bawaan (dibuat seeder). */
    public static function komponenPph21(): ?GajiKomponen
    {
        return GajiKomponen::query()->where('kode', self::KODE_PPH21)->first();
    }
}
