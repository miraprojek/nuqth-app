<?php

namespace App\Accounting;

use App\Accounting\PostingRules\PembayaranDiterima;
use App\Agent\ActorContext;
use App\Enums\MetodeBayar;
use App\Enums\StatusTagihan;
use App\Models\Pembayaran;
use App\Models\PembayaranAlokasi;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Models\TitipanMutasi;
use App\Support\Keuangan\Penomoran;
use App\Support\Notifikasi\Peristiwa;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pembayaran tagihan santri (dipakai TerimaPembayaran, VerifikasiBuktiTransfer, webhook gateway,
 * dan pemakaian titipan): alokasi ke tagihan (manual atau otomatis jatuh tempo terlama dulu), nomor kwitansi,
 * subledger, dan jurnal. Kelebihan bayar ditolak kecuali `$lebihJadiTitipan` — selisihnya menjadi saldo
 * Titipan Santri (liabilitas) yang dapat dipakai untuk tagihan berikutnya (Fase 7, D-082).
 */
final class PencatatPembayaran
{
    public function __construct(private readonly JurnalPoster $poster) {}

    /**
     * @param  list<array{tagihan_id: int, jumlah: int}>|null  $alokasi  null = otomatis (FIFO jatuh tempo)
     * @param  array{ref_gateway?: string|null, payment_invoice_id?: int|null}  $tambahan
     *
     * @throws ValidationException
     */
    public function catat(Santri $santri, string $tanggal, MetodeBayar $metode, int $akunKasId, int $jumlah, int $kodeUnik, ?string $penyetor, ?string $catatan, ?array $alokasi = null, bool $lebihJadiTitipan = false, array $tambahan = []): Pembayaran
    {
        $terbuka = Tagihan::query()->withoutGlobalScopes(['unit'])
            ->where('santri_id', $santri->id)
            ->where('unit_id', $santri->unit_id)
            ->whereIn('status', [StatusTagihan::Belum, StatusTagihan::Sebagian])
            ->orderBy('jatuh_tempo')->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $totalSisa = $terbuka->sum(fn (Tagihan $t): int => $t->sisa());

        if ($jumlah > $totalSisa && ! $lebihJadiTitipan) {
            throw ValidationException::withMessages(['jumlah' => sprintf(
                'Jumlah %s melebihi sisa tagihan %s (%s). Centang "Kelebihan menjadi titipan" untuk menyimpan selisihnya sebagai saldo titipan.',
                Rupiah::format($jumlah), istilah('santri'), Rupiah::format($totalSisa),
            )]);
        }

        $rencana = $alokasi === null
            ? $this->fifo($terbuka->values()->all(), min($jumlah, $totalSisa))
            : $this->manual($terbuka->all(), $alokasi, $jumlah, $lebihJadiTitipan);

        $dialokasikan = array_sum($rencana);
        $titipan = $jumlah - $dialokasikan;

        $tgl = Carbon::parse($tanggal);
        $pembayaran = Pembayaran::query()->create([
            'nomor' => Penomoran::berikut('pembayaran', 'KW-'.$tgl->format('Ym').'-'),
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'tanggal' => $tanggal,
            'metode' => $metode,
            'akun_kas_id' => $akunKasId,
            'jumlah' => $dialokasikan,
            'kode_unik' => $kodeUnik,
            'titipan' => $titipan,
            'jumlah_diterima' => $dialokasikan + $titipan + $kodeUnik,
            'penyetor' => $penyetor,
            'catatan' => $catatan,
            'ref_gateway' => $tambahan['ref_gateway'] ?? null,
            'payment_invoice_id' => $tambahan['payment_invoice_id'] ?? null,
            'status' => Pembayaran::DITERIMA,
            'diterima_oleh' => ActorContext::current()?->userId,
        ]);

        $baris = [];

        foreach ($rencana as $tagihanId => $nilai) {
            PembayaranAlokasi::query()->create(['pembayaran_id' => $pembayaran->id, 'tagihan_id' => $tagihanId, 'jumlah' => $nilai]);
            Subledger::hitungUlang($tagihanId);
            $baris[] = ['jumlah' => $nilai, 'dana' => $terbuka[$tagihanId]->dana];
        }

        $jurnal = $this->poster->posting(PembayaranDiterima::entri(
            PetaAkun::muat(), $tanggal, $santri->unit_id, $akunKasId, $baris, $kodeUnik,
            "Pembayaran {$pembayaran->nomor} — {$santri->nama}", $pembayaran->id, $santri->id, $titipan,
        ));

        $pembayaran->forceFill(['jurnal_id' => $jurnal->id])->save();

        if ($titipan > 0) {
            TitipanMutasi::query()->create([
                'santri_id' => $santri->id, 'unit_id' => $santri->unit_id, 'tanggal' => $tanggal, 'jenis' => Titipan::MASUK,
                'jumlah' => $titipan, 'pembayaran_id' => $pembayaran->id, 'status' => 'aktif', 'jurnal_id' => $jurnal->id,
                'keterangan' => "Kelebihan bayar {$pembayaran->nomor}",
            ]);
        }

        Peristiwa::pembayaranDiterima($pembayaran, $santri);

        return $pembayaran;
    }

    /**
     * @param  list<Tagihan>  $tagihan
     * @return array<int, int>
     */
    private function fifo(array $tagihan, int $jumlah): array
    {
        $rencana = [];

        foreach ($tagihan as $t) {
            if ($jumlah <= 0) {
                break;
            }

            $nilai = min($t->sisa(), $jumlah);

            if ($nilai > 0) {
                $rencana[$t->id] = $nilai;
                $jumlah -= $nilai;
            }
        }

        return $rencana;
    }

    /**
     * @param  array<int, Tagihan>  $terbuka
     * @param  list<array{tagihan_id: int, jumlah: int}>  $alokasi
     * @return array<int, int>
     *
     * @throws ValidationException
     */
    private function manual(array $terbuka, array $alokasi, int $jumlah, bool $lebihJadiTitipan): array
    {
        $rencana = [];

        foreach ($alokasi as $a) {
            $id = (int) $a['tagihan_id'];
            $nilai = (int) $a['jumlah'];

            if ($nilai <= 0) {
                continue;
            }

            $t = $terbuka[$id] ?? null;

            if ($t === null) {
                throw ValidationException::withMessages(['alokasi' => 'Tagihan yang dipilih tidak terbuka atau bukan milik '.istilah('santri').' ini.']);
            }

            $rencana[$id] = ($rencana[$id] ?? 0) + $nilai;

            if ($rencana[$id] > $t->sisa()) {
                throw ValidationException::withMessages(['alokasi' => "Alokasi ke {$t->nomor} melebihi sisanya (".Rupiah::format($t->sisa()).').']);
            }
        }

        $total = array_sum($rencana);

        if ($total > $jumlah || (! $lebihJadiTitipan && $total !== $jumlah)) {
            throw ValidationException::withMessages(['alokasi' => 'Total alokasi harus sama dengan jumlah pembayaran.']);
        }

        return $rencana;
    }
}
