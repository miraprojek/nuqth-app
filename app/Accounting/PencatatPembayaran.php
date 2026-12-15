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
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pembayaran tagihan santri (dipakai TerimaPembayaran & VerifikasiBuktiTransfer):
 * alokasi ke tagihan (manual atau otomatis jatuh tempo terlama dulu), nomor kwitansi, subledger, dan jurnal.
 * Lebih bayar ditolak (titipan/deposit belum didukung di Fase 6).
 */
final class PencatatPembayaran
{
    public function __construct(private readonly JurnalPoster $poster) {}

    /**
     * @param  list<array{tagihan_id: int, jumlah: int}>|null  $alokasi  null = otomatis (FIFO jatuh tempo)
     *
     * @throws ValidationException
     */
    public function catat(Santri $santri, string $tanggal, MetodeBayar $metode, int $akunKasId, int $jumlah, int $kodeUnik, ?string $penyetor, ?string $catatan, ?array $alokasi = null): Pembayaran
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

        if ($jumlah > $totalSisa) {
            throw ValidationException::withMessages(['jumlah' => sprintf(
                'Jumlah %s melebihi sisa tagihan %s (%s). Kelebihan bayar belum dapat dicatat sebagai titipan.',
                Rupiah::format($jumlah), istilah('santri'), Rupiah::format($totalSisa),
            )]);
        }

        $rencana = $alokasi === null ? $this->fifo($terbuka->values()->all(), $jumlah) : $this->manual($terbuka->all(), $alokasi, $jumlah);

        $tgl = Carbon::parse($tanggal);
        $pembayaran = Pembayaran::query()->create([
            'nomor' => Penomoran::berikut('pembayaran', 'KW-'.$tgl->format('Ym').'-'),
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'tanggal' => $tanggal,
            'metode' => $metode,
            'akun_kas_id' => $akunKasId,
            'jumlah' => $jumlah,
            'kode_unik' => $kodeUnik,
            'jumlah_diterima' => $jumlah + $kodeUnik,
            'penyetor' => $penyetor,
            'catatan' => $catatan,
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
            "Pembayaran {$pembayaran->nomor} — {$santri->nama}", $pembayaran->id, $santri->id,
        ));

        $pembayaran->forceFill(['jurnal_id' => $jurnal->id])->save();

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
    private function manual(array $terbuka, array $alokasi, int $jumlah): array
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

        if (array_sum($rencana) !== $jumlah) {
            throw ValidationException::withMessages(['alokasi' => 'Total alokasi harus sama dengan jumlah pembayaran.']);
        }

        return $rencana;
    }
}
