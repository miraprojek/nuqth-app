<?php

namespace App\Accounting;

use App\Accounting\PostingRules\UtangDibayar;
use App\Accounting\PostingRules\UtangDicatat;
use App\Enums\StatusDokumen;
use App\Models\BuktiPotong;
use App\Models\Utang;
use App\Models\UtangPembayaran;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Utang usaha ke vendor (D-085): pencatatan (D beban/aset/persediaan / K Utang Usaha) dan pembayaran
 * (D Utang Usaha / K Kas, dikurangi PPh 23 yang dipotong → K Utang Pajak + bukti potong).
 */
final class UtangUsaha
{
    public const TARIF_PPH23_BP = 200; // 2% (jasa), basis poin

    public function __construct(private readonly JurnalPoster $poster) {}

    public function posting(Utang $utang): Utang
    {
        $utang->loadMissing('vendor');
        $jurnal = $this->poster->posting(UtangDicatat::entri(PetaAkun::muat(), $utang->tanggal->toDateString(), $utang->unit_id, $utang->akun_debit_id,
            $utang->jumlah, $utang->dana, "Utang {$utang->nomor} — ".($utang->vendor->nama ?? '-').": {$utang->keterangan}", $utang->id));
        $utang->forceFill(['status' => StatusDokumen::Belum, 'jurnal_id' => $jurnal->id])->save();

        return $utang;
    }

    /**
     * @throws ValidationException
     */
    public function bayar(Utang $utang, string $tanggal, int $jumlah, int $akunKasId): UtangPembayaran
    {
        if (! in_array($utang->status, [StatusDokumen::Belum, StatusDokumen::Sebagian], true)) {
            throw ValidationException::withMessages(['utang_id' => "Utang {$utang->nomor} tidak dapat dibayar (status {$utang->status->getLabel()})."]);
        }

        if ($jumlah > $utang->sisa()) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi sisa utang ('.Rupiah::format($utang->sisa()).').']);
        }

        $pph = $utang->kena_pph23 ? intdiv($jumlah * self::TARIF_PPH23_BP + 5000, 10000) : 0;
        $bayar = UtangPembayaran::query()->create([
            'nomor' => Penomoran::berikut('utang_pembayaran', 'BU-'.Carbon::parse($tanggal)->format('Ym').'-'),
            'utang_id' => $utang->id, 'tanggal' => $tanggal, 'jumlah' => $jumlah, 'pph23' => $pph, 'akun_kas_id' => $akunKasId, 'status' => 'aktif',
        ]);
        $jurnal = $this->poster->posting(UtangDibayar::entri(PetaAkun::muat(), $tanggal, $utang->unit_id, $akunKasId, $jumlah, $pph, $utang->dana,
            "Bayar utang {$utang->nomor} ({$bayar->nomor})", $bayar->id));
        $bayar->forceFill(['jurnal_id' => $jurnal->id])->save();

        $terbayar = $utang->terbayar + $jumlah;
        $utang->forceFill(['terbayar' => $terbayar, 'status' => $terbayar >= $utang->jumlah ? StatusDokumen::Lunas : StatusDokumen::Sebagian])->save();

        if ($pph > 0) {
            $tgl = Carbon::parse($tanggal);
            $utang->loadMissing('vendor');
            BuktiPotong::query()->create([
                'nomor' => Penomoran::berikut('bukti_potong', sprintf('BP23-%04d%02d-', $tgl->year, $tgl->month)),
                'jenis' => 'pph23', 'tahun' => $tgl->year, 'bulan' => $tgl->month, 'penerima_type' => 'vendor', 'penerima_id' => $utang->vendor_id,
                'nama_penerima' => (string) ($utang->vendor->nama ?? '-'), 'npwp' => $utang->vendor->npwp ?? null, 'bruto' => $jumlah,
                'tarif_bp' => self::TARIF_PPH23_BP, 'pph' => $pph, 'sumber_type' => 'utang_pembayaran', 'sumber_id' => $bayar->id,
                'status' => StatusDokumen::Terutang,
            ]);
        }

        return $bayar;
    }
}
