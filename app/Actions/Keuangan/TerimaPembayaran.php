<?php

namespace App\Actions\Keuangan;

use App\Accounting\PencatatPembayaran;
use App\Accounting\PetaAkun;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Models\Akun;
use App\Models\Santri;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Terima pembayaran tagihan santri secara tunai atau transfer manual (SPEC §6.11). Transfer manual dapat
 * memakai kode unik 2 digit per santri (masuk sebagai pendapatan lain-lain). Menghasilkan kwitansi. R2.
 *
 * Kelebihan bayar ditolak kecuali `lebih_jadi_titipan` = true: selisihnya menjadi saldo titipan santri (D-082).
 *
 * Input: santri_id, jumlah, metode (tunai|transfer), tanggal?, akun_kas_id?, pakai_kode_unik?, penyetor?, catatan?, alokasi?[{tagihan_id, jumlah}], lebih_jadi_titipan?
 */
final class TerimaPembayaran extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PencatatPembayaran $kasir) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terima pembayaran';
    }

    public function permission(): string
    {
        return 'pembayaran.terima';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'metode' => ['required', Rule::in([MetodeBayar::Tunai->value, MetodeBayar::Transfer->value])],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'akun_kas_id' => ['nullable', 'integer', 'exists:akun,id'],
            'pakai_kode_unik' => ['sometimes', 'boolean'],
            'lebih_jadi_titipan' => ['sometimes', 'boolean'],
            'penyetor' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'alokasi' => ['nullable', 'array'],
            'alokasi.*.tagihan_id' => ['required', 'integer'],
            'alokasi.*.jumlah' => ['required', 'integer', 'min:0'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $metode = MetodeBayar::from((string) $input['metode']);
        $akunKasId = self::akunKas($input['akun_kas_id'] ?? null, $metode);
        $kodeUnik = $metode === MetodeBayar::Transfer && (bool) ($input['pakai_kode_unik'] ?? false) ? $santri->kode_unik_bayar : 0;

        $alokasi = null;

        if (! empty($input['alokasi'])) {
            $alokasi = array_values(array_map(fn (array $a): array => ['tagihan_id' => (int) $a['tagihan_id'], 'jumlah' => (int) $a['jumlah']], (array) $input['alokasi']));
        }

        $pembayaran = $this->kasir->catat(
            $santri, (string) ($input['tanggal'] ?? Carbon::today()->toDateString()), $metode, $akunKasId, (int) $input['jumlah'], $kodeUnik,
            $input['penyetor'] ?? null, $input['catatan'] ?? null, $alokasi, (bool) ($input['lebih_jadi_titipan'] ?? false),
        );

        return ActionResult::ok(
            data: ['id' => $pembayaran->id, 'nomor' => $pembayaran->nomor, 'jumlah_diterima' => $pembayaran->jumlah_diterima, 'titipan' => $pembayaran->titipan],
            subject: $pembayaran,
            before: [],
            after: ['nomor' => $pembayaran->nomor, 'santri_id' => $santri->id, 'metode' => $metode->value, 'jumlah' => $pembayaran->jumlah, 'titipan' => $pembayaran->titipan, 'kode_unik' => $kodeUnik],
            message: "Pembayaran {$pembayaran->nomor} ".Rupiah::format($pembayaran->jumlah_diterima).' diterima.'
                .($pembayaran->titipan > 0 ? ' Kelebihan '.Rupiah::format($pembayaran->titipan).' masuk saldo titipan.' : ''),
        );
    }

    /**
     * Akun kas/bank penerima: pilihan pengguna (wajib akun kas/bank aktif) atau bawaan sesuai metode.
     *
     * @throws ValidationException
     */
    public static function akunKas(mixed $akunKasId, MetodeBayar $metode): int
    {
        if (is_numeric($akunKasId)) {
            $akun = Akun::query()->whereKey((int) $akunKasId)->where('is_kas_bank', true)->where('is_aktif', true)->first();

            if ($akun === null) {
                throw ValidationException::withMessages(['akun_kas_id' => 'Pilih akun kas/bank yang aktif.']);
            }

            return $akun->id;
        }

        return PetaAkun::muat()->id($metode === MetodeBayar::Tunai ? PetaAkun::KAS_TUNAI : PetaAkun::BANK_UTAMA);
    }
}
