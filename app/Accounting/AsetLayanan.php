<?php

namespace App\Accounting;

use App\Accounting\PostingRules\AsetDiperoleh;
use App\Accounting\PostingRules\PenyusutanBulanan;
use App\Enums\StatusDokumen;
use App\Models\AsetTetap;
use App\Models\Penyusutan;
use App\Models\Utang;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;

/**
 * Aset tetap & penyusutan garis lurus otomatis (D-086).
 *
 * - Perolehan kas: D Aset / K Kas; perolehan utang: D Aset / K Utang Usaha + dokumen utang ke vendor;
 *   saldo awal: tanpa jurnal (nilai sudah masuk lewat Saldo Awal), akumulasi awal dicatat.
 * - Penyusutan mulai bulan setelah bulan perolehan, satu jurnal per unit per bulan, idempoten per aset-bulan.
 */
final class AsetLayanan
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function posting(AsetTetap $aset): AsetTetap
    {
        if ($aset->cara_perolehan === 'saldo_awal') {
            $aset->forceFill(['status' => StatusDokumen::Aktif, 'akumulasi' => $aset->akumulasi_awal])->save();

            return $aset;
        }

        $peta = PetaAkun::muat();
        $kredit = $aset->cara_perolehan === 'kas' ? (int) $aset->akun_kas_id : $peta->id(PetaAkun::UTANG_USAHA);
        $jurnal = $this->poster->posting(AsetDiperoleh::entri($aset->tanggal_perolehan->toDateString(), $aset->unit_id, $aset->akun_aset_id, $kredit,
            $aset->harga_perolehan, $aset->dana, "Perolehan aset {$aset->kode} — {$aset->nama}", $aset->id));
        $aset->forceFill(['status' => StatusDokumen::Aktif, 'jurnal_id' => $jurnal->id, 'akumulasi' => $aset->akumulasi_awal])->save();

        if ($aset->cara_perolehan === 'utang') {
            Utang::query()->create([
                'nomor' => Penomoran::berikut('utang', 'UT-'.$aset->tanggal_perolehan->format('Ym').'-'),
                'vendor_id' => $aset->vendor_id, 'unit_id' => $aset->unit_id, 'tanggal' => $aset->tanggal_perolehan,
                'jatuh_tempo' => $aset->tanggal_perolehan->copy()->addDays(30), 'keterangan' => "Pembelian aset {$aset->kode} — {$aset->nama}",
                'akun_debit_id' => $aset->akun_aset_id, 'dana' => $aset->dana, 'jumlah' => $aset->harga_perolehan,
                'status' => StatusDokumen::Belum, 'jurnal_id' => $jurnal->id,
            ]);
        }

        return $aset;
    }

    /**
     * Susutkan semua aset aktif untuk satu bulan.
     *
     * @return array{jurnal: list<string>, aset: int, total: int}
     */
    public function susutkan(int $tahun, int $bulan): array
    {
        $akhir = Carbon::create($tahun, $bulan, 1)->endOfMonth();
        $label = $akhir->translatedFormat('F Y');
        $sudah = Penyusutan::query()->where('tahun', $tahun)->where('bulan', $bulan)->pluck('aset_tetap_id')->all();

        $aset = AsetTetap::query()->withoutGlobalScopes()
            ->where('status', StatusDokumen::Aktif->value)->where('umur_bulan', '>', 0)
            ->whereDate('tanggal_perolehan', '<', $akhir->copy()->startOfMonth()->toDateString())
            ->whereNotIn('id', $sudah)
            ->orderBy('id')->lockForUpdate()->get();

        $hasil = ['jurnal' => [], 'aset' => 0, 'total' => 0];

        foreach ($aset->groupBy(fn (AsetTetap $a): string => (string) ($a->unit_id ?? 0)) as $kelompok) {
            $rincian = [];

            foreach ($kelompok as $a) {
                $jml = PenyusutanBulanan::jumlahBulan($a->harga_perolehan, $a->nilai_residu, $a->umur_bulan, $a->akumulasi);

                if ($jml > 0) {
                    $rincian[] = ['aset' => $a, 'jumlah' => $jml];
                }
            }

            if ($rincian === []) {
                continue;
            }

            $unitId = $kelompok->first()->unit_id;
            $jurnal = $this->poster->posting(PenyusutanBulanan::entri(PetaAkun::muat(), $akhir->toDateString(), $unitId,
                array_map(fn (array $r): array => ['nama' => $r['aset']->nama, 'jumlah' => $r['jumlah'], 'dana' => $r['aset']->dana], $rincian),
                $label, $tahun * 100 + $bulan));

            foreach ($rincian as $r) {
                Penyusutan::query()->create(['aset_tetap_id' => $r['aset']->id, 'tahun' => $tahun, 'bulan' => $bulan, 'jumlah' => $r['jumlah'], 'jurnal_id' => $jurnal->id]);
                $r['aset']->forceFill(['akumulasi' => $r['aset']->akumulasi + $r['jumlah']])->save();
                $hasil['aset']++;
                $hasil['total'] += $r['jumlah'];
            }

            $hasil['jurnal'][] = $jurnal->nomor;
        }

        return $hasil;
    }
}
