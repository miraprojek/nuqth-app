<?php

namespace App\Actions\Keuangan;

use App\Accounting\PencatatPembayaran;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Enums\StatusBuktiTransfer;
use App\Models\BuktiTransfer;
use App\Models\Santri;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi bukti transfer manual oleh bendahara (SPEC §6.11): bukti cocok → dicatat sebagai pembayaran
 * (kwitansi + jurnal). Kode unik 2 digit santri dikenali dari 3 digit terakhir nominal transfer. R2.
 *
 * Input: id, akun_kas_id?, tanggal?, alokasi?[{tagihan_id, jumlah}]
 */
final class VerifikasiBuktiTransfer extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PencatatPembayaran $kasir) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Verifikasi bukti transfer';
    }

    public function permission(): string
    {
        return 'pembayaran.verifikasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, BuktiTransfer::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:bukti_transfer,id'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'alokasi' => ['nullable', 'array'],
            'alokasi.*.tagihan_id' => ['required', 'integer'],
            'alokasi.*.jumlah' => ['required', 'integer', 'min:0'],
        ];
    }

    /** Kode unik yang terkandung pada nominal transfer (3 digit terakhir = kode unik santri), atau 0. */
    public static function kodeUnikDari(int $jumlahTransfer, int $kodeSantri): int
    {
        return $kodeSantri > 0 && $jumlahTransfer > $kodeSantri && $jumlahTransfer % 1000 === $kodeSantri ? $kodeSantri : 0;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bukti = BuktiTransfer::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($bukti->status !== StatusBuktiTransfer::Menunggu) {
            throw ValidationException::withMessages(['id' => 'Bukti transfer ini sudah '.$bukti->status->getLabel().'.']);
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail($bukti->santri_id);

        if ($bukti->tujuan === 'tabungan') {
            return $this->setorTabungan($actor, $bukti, $santri, $input);
        }
        $kodeUnik = self::kodeUnikDari($bukti->jumlah_transfer, $santri->kode_unik_bayar);

        $alokasi = null;

        if (! empty($input['alokasi'])) {
            $alokasi = array_values(array_map(fn (array $a): array => ['tagihan_id' => (int) $a['tagihan_id'], 'jumlah' => (int) $a['jumlah']], (array) $input['alokasi']));
        }

        $pembayaran = $this->kasir->catat(
            $santri,
            (string) ($input['tanggal'] ?? $bukti->tanggal_transfer->toDateString()),
            MetodeBayar::Transfer,
            TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer),
            $bukti->jumlah_transfer - $kodeUnik,
            $kodeUnik,
            $bukti->nama_pengirim,
            trim('Bukti transfer #'.$bukti->id.' '.($bukti->bank_pengirim ?? '')),
            $alokasi,
        );

        $bukti->forceFill([
            'status' => StatusBuktiTransfer::Diverifikasi,
            'pembayaran_id' => $pembayaran->id,
            'diverifikasi_oleh' => $actor->userId,
            'diverifikasi_pada' => now(),
        ])->save();

        return ActionResult::ok(
            data: ['id' => $bukti->id, 'pembayaran_id' => $pembayaran->id, 'nomor' => $pembayaran->nomor, 'kode_unik' => $kodeUnik],
            subject: $bukti,
            before: ['status' => StatusBuktiTransfer::Menunggu->value],
            after: ['status' => StatusBuktiTransfer::Diverifikasi->value, 'pembayaran' => $pembayaran->nomor],
            message: "Bukti transfer diverifikasi → kwitansi {$pembayaran->nomor} ".Rupiah::format($pembayaran->jumlah_diterima).'.',
        );
    }

    /**
     * Bukti bertujuan tabungan (konfirmasi wali dari Portal, D-118): seluruh nominal menjadi setoran tabungan
     * santri lewat logika MutasiTabunganSantri (jurnal titipan, D-090) dalam transaksi yang sama.
     *
     * @param  array<string, mixed>  $input
     */
    private function setorTabungan(Actor $actor, BuktiTransfer $bukti, Santri $santri, array $input): ActionResult
    {
        $mutasi = app(MutasiTabunganSantri::class)->handle($actor, [
            'santri_id' => $santri->id,
            'jenis' => 'setor',
            'jumlah' => $bukti->jumlah_transfer,
            'akun_kas_id' => TerimaPembayaran::akunKas($input['akun_kas_id'] ?? null, MetodeBayar::Transfer),
            'tanggal' => (string) ($input['tanggal'] ?? $bukti->tanggal_transfer->toDateString()),
            'keterangan' => 'Setoran via transfer wali (bukti #'.$bukti->id.')',
        ]);

        $bukti->forceFill([
            'status' => StatusBuktiTransfer::Diverifikasi,
            'tabungan_mutasi_id' => $mutasi->data['id'] ?? null,
            'diverifikasi_oleh' => $actor->userId,
            'diverifikasi_pada' => now(),
        ])->save();

        return ActionResult::ok(
            data: ['id' => $bukti->id, 'tabungan_mutasi_id' => $mutasi->data['id'] ?? null, 'nomor' => $mutasi->data['nomor'] ?? null],
            subject: $bukti,
            before: ['status' => StatusBuktiTransfer::Menunggu->value],
            after: ['status' => StatusBuktiTransfer::Diverifikasi->value, 'tujuan' => 'tabungan', 'mutasi' => $mutasi->data['nomor'] ?? null],
            message: 'Bukti transfer diverifikasi → setoran tabungan '.Rupiah::format($bukti->jumlah_transfer).'.',
        );
    }
}
