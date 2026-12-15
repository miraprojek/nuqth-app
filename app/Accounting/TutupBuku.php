<?php

namespace App\Accounting;

use App\Accounting\PostingRules\PenutupanTahun;
use App\Enums\Dana;
use App\Enums\StatusBuktiTransfer;
use App\Enums\StatusTransaksi;
use App\Enums\TipeAkun;
use App\Models\Akun;
use App\Models\BuktiTransfer;
use App\Models\JurnalDraf;
use App\Models\KasTransaksi;
use App\Models\OpnameKas;
use App\Models\PeriodeAkuntansi;
use App\Models\RekonsiliasiBank;
use App\Queries\Keuangan\SaldoAkun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tutup buku bulanan/tahunan (SPEC §6.11, §9 butir 4). Periode ditutup berurutan; Desember sekaligus
 * membuat jurnal penutupan yang memindahkan saldo pendapatan & beban ke aset neto per dana dan per unit.
 */
final class TutupBuku
{
    public function __construct(private readonly JurnalPoster $poster) {}

    /**
     * @return array{penghalang: list<string>, peringatan: list<string>, dampak: list<string>, ringkasan: array<string, int>}
     */
    public function pemeriksaan(int $tahun, int $bulan): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhir = $awal->copy()->endOfMonth();
        $label = $awal->translatedFormat('F Y');
        $penghalang = [];
        $peringatan = [];

        $periode = PeriodeAkuntansi::query()->where('tahun', $tahun)->where('bulan', $bulan)->first();

        if ($periode?->ditutup()) {
            $penghalang[] = "Periode {$label} sudah ditutup.";
        }

        if ($akhir->copy()->startOfDay()->gte(Carbon::today())) {
            $penghalang[] = "Periode {$label} belum berakhir.";
        }

        $sebelumnya = PeriodeAkuntansi::query()
            ->where('status', PeriodeAkuntansi::TERBUKA)
            ->where(fn ($q) => $q->where('tahun', '<', $tahun)->orWhere(fn ($q) => $q->where('tahun', $tahun)->where('bulan', '<', $bulan)))
            ->orderBy('tahun')->orderBy('bulan')
            ->first();

        if ($sebelumnya !== null) {
            $penghalang[] = "Tutup dulu periode {$sebelumnya->label()} (tutup buku berurutan).";
        }

        $tidakSeimbang = DB::query()->fromSub(
            DB::table('jurnal_baris as jb')->join('jurnal as j', 'j.id', '=', 'jb.jurnal_id')
                ->whereBetween('j.tanggal', [$awal->toDateString(), $akhir->toDateString()])
                ->groupBy('jb.jurnal_id')
                ->havingRaw('SUM(jb.debit) <> SUM(jb.kredit)')
                ->select('jb.jurnal_id'),
            't',
        )->count();

        if ($tidakSeimbang > 0) {
            $penghalang[] = "{$tidakSeimbang} jurnal tidak seimbang di periode ini.";
        }

        $menunggu = KasTransaksi::query()->withoutGlobalScopes(['unit'])->where('status', StatusTransaksi::MenungguPersetujuan)
            ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])->count()
            + JurnalDraf::query()->withoutGlobalScopes(['unit'])->where('status', StatusTransaksi::MenungguPersetujuan)
                ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])->count();

        if ($menunggu > 0) {
            $penghalang[] = "{$menunggu} transaksi besar di periode ini masih menunggu persetujuan.";
        }

        $bukti = BuktiTransfer::query()->withoutGlobalScopes(['unit'])->where('status', StatusBuktiTransfer::Menunggu)
            ->where('tanggal_transfer', '<=', $akhir->toDateString())->count();

        if ($bukti > 0) {
            $peringatan[] = "{$bukti} bukti transfer sampai akhir periode belum diverifikasi.";
        }

        $kasTunai = Akun::query()->where('is_kas_bank', true)->where('jenis_kas', 'tunai')->where('is_aktif', true)->pluck('id');
        $sudahOpname = OpnameKas::query()->whereIn('akun_kas_id', $kasTunai)->where('tahun', $tahun)->where('bulan', $bulan)->exists();

        if ($kasTunai->isNotEmpty() && ! $sudahOpname) {
            $peringatan[] = "Opname kas fisik {$label} belum dicatat.";
        }

        $bank = Akun::query()->where('is_kas_bank', true)->where('jenis_kas', 'bank')->where('is_aktif', true)->pluck('id');
        $sudahRekon = RekonsiliasiBank::query()->whereIn('akun_kas_id', $bank)->where('tahun', $tahun)->where('bulan', $bulan)->count();

        if ($bank->isNotEmpty() && $sudahRekon < $bank->count()) {
            $peringatan[] = "Rekonsiliasi bank {$label} belum lengkap ({$sudahRekon}/{$bank->count()} rekening).";
        }

        $ringkasan = $this->ringkasan($awal->toDateString(), $akhir->toDateString());
        $dampak = [
            "Periode {$label} dikunci: tidak ada posting baru bertanggal {$awal->format('d/m/Y')}–{$akhir->format('d/m/Y')}.",
            "{$ringkasan['jurnal']} jurnal, pendapatan ".Rupiah::format($ringkasan['pendapatan']).', beban '.Rupiah::format($ringkasan['beban']).', surplus '.Rupiah::format($ringkasan['pendapatan'] - $ringkasan['beban']).'.',
            'Koreksi sesudahnya memakai jurnal pembalik bertanggal periode terbuka.',
        ];

        if ($bulan === 12) {
            $dampak[] = "Jurnal penutupan tahun {$tahun} dibuat: saldo pendapatan & beban dipindahkan ke aset neto per dana.";
        }

        return ['penghalang' => $penghalang, 'peringatan' => $peringatan, 'dampak' => $dampak, 'ringkasan' => $ringkasan];
    }

    /**
     * @throws ValidationException
     */
    public function laksanakan(int $tahun, int $bulan, ?int $olehUserId): PeriodeAkuntansi
    {
        $periode = PeriodeAkuntansi::query()->firstOrCreate(['tahun' => $tahun, 'bulan' => $bulan], ['status' => PeriodeAkuntansi::TERBUKA]);
        $periode = PeriodeAkuntansi::query()->lockForUpdate()->findOrFail($periode->id);

        $cek = $this->pemeriksaan($tahun, $bulan);

        if ($cek['penghalang'] !== []) {
            throw ValidationException::withMessages(['periode' => $cek['penghalang']]);
        }

        if ($bulan === 12) {
            $this->penutupanTahun($tahun);
        }

        $periode->forceFill(['status' => PeriodeAkuntansi::DITUTUP, 'ditutup_pada' => now(), 'ditutup_oleh' => $olehUserId])->save();

        return $periode;
    }

    /**
     * @return array{jurnal: int, pendapatan: int, beban: int}
     */
    public function ringkasan(string $dari, string $sampai): array
    {
        $tipe = Akun::query()->pluck('tipe', 'id');
        $pendapatan = 0;
        $beban = 0;

        foreach (SaldoAkun::perAkun($dari, $sampai, tanpaPenutupan: true) as $akunId => $m) {
            $t = $tipe[$akunId] ?? null;

            if ($t === TipeAkun::Pendapatan) {
                $pendapatan += $m['kredit'] - $m['debit'];
            } elseif ($t === TipeAkun::Beban) {
                $beban += $m['debit'] - $m['kredit'];
            }
        }

        $jurnal = DB::table('jurnal')->whereBetween('tanggal', [$dari, $sampai])->count();

        return ['jurnal' => $jurnal, 'pendapatan' => $pendapatan, 'beban' => $beban];
    }

    private function penutupanTahun(int $tahun): void
    {
        $nominal = Akun::query()->whereIn('tipe', [TipeAkun::Pendapatan, TipeAkun::Beban])->pluck('id')->flip();
        $perUnit = [];

        foreach (SaldoAkun::perAkunDanaUnit("{$tahun}-01-01", "{$tahun}-12-31") as $r) {
            if (isset($nominal[$r['akun_id']]) && $r['bersih'] !== 0) {
                $perUnit[$r['unit_id'] ?? 0][] = ['akun_id' => $r['akun_id'], 'dana' => Dana::from($r['dana']), 'bersih' => $r['bersih']];
            }
        }

        $peta = PetaAkun::muat();

        foreach ($perUnit as $unitId => $saldo) {
            $draft = PenutupanTahun::entri($peta, "{$tahun}-12-31", $tahun, $saldo, $unitId === 0 ? null : $unitId);

            if ($draft !== null) {
                $this->poster->posting($draft);
            }
        }
    }
}
