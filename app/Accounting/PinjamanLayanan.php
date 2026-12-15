<?php

namespace App\Accounting;

use App\Accounting\PostingRules\PinjamanPegawai as AturanPinjaman;
use App\Enums\StatusDokumen;
use App\Models\PinjamanAngsuran;
use App\Models\PinjamanPegawai;
use Illuminate\Validation\ValidationException;

/**
 * Pinjaman (kasbon) pegawai (D-085): pencairan D Piutang Pegawai / K Kas; angsuran lewat potongan gaji
 * (Penggajian) atau tunai D Kas / K Piutang Pegawai.
 */
final class PinjamanLayanan
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function cairkan(PinjamanPegawai $p): PinjamanPegawai
    {
        $p->loadMissing('pegawai');
        $jurnal = $this->poster->posting(AturanPinjaman::pencairan(PetaAkun::muat(), $p->tanggal->toDateString(), $p->unit_id, $p->akun_kas_id, $p->jumlah,
            "Pinjaman {$p->nomor} — ".($p->pegawai?->nama() ?? '-'), $p->id));
        $p->forceFill(['status' => StatusDokumen::Aktif, 'jurnal_id' => $jurnal->id])->save();

        return $p;
    }

    /**
     * @throws ValidationException
     */
    public function angsurTunai(PinjamanPegawai $p, string $tanggal, int $jumlah, int $akunKasId): PinjamanAngsuran
    {
        if ($p->status !== StatusDokumen::Aktif) {
            throw ValidationException::withMessages(['pinjaman_pegawai_id' => "Pinjaman {$p->nomor} tidak aktif."]);
        }

        if ($jumlah > $p->sisa()) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi sisa pinjaman ('.Rupiah::format($p->sisa()).').']);
        }

        $a = PinjamanAngsuran::query()->create([
            'pinjaman_pegawai_id' => $p->id, 'tanggal' => $tanggal, 'jumlah' => $jumlah, 'sumber' => 'tunai', 'akun_kas_id' => $akunKasId, 'status' => 'aktif',
        ]);
        $jurnal = $this->poster->posting(AturanPinjaman::angsuranTunai(PetaAkun::muat(), $tanggal, $p->unit_id, $akunKasId, $jumlah, "Angsuran tunai {$p->nomor}", $a->id));
        $a->forceFill(['jurnal_id' => $jurnal->id])->save();
        $terbayar = $p->terbayar + $jumlah;
        $p->forceFill(['terbayar' => $terbayar, 'status' => $terbayar >= $p->jumlah ? StatusDokumen::Lunas : StatusDokumen::Aktif])->save();

        return $a;
    }
}
