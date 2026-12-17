<?php

namespace App\Actions\Portal;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusBuktiTransfer;
use App\Enums\StatusDokumen;
use App\Models\BuktiTransfer;
use App\Models\Santri;
use App\Models\TopupRequest;
use App\Support\FeatureFlags;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wali mengonfirmasi transfer dari Portal (SPEC §11; D-118). Tujuan:
 *  - `tagihan`  → BuktiTransfer sumber=wali (diverifikasi bendahara → kwitansi, alur Fase 6);
 *  - `tabungan` → BuktiTransfer tujuan=tabungan (diverifikasi → setoran tabungan santri);
 *  - `saldo`    → permintaan top-up saldo koperasi (TopupRequest + bukti).
 * Berkas bukti disimpan controller di disk privat `local`; Action hanya menerima path-nya. R1.
 *
 * Input: santri_id, tujuan, tanggal_transfer, jumlah_transfer, bank_pengirim?, nama_pengirim?, berkas_path, catatan?
 */
final class KonfirmasiTransferWali extends Action
{
    use KepemilikanPortal;

    public const TUJUAN = ['tagihan' => 'Pembayaran tagihan', 'tabungan' => 'Setoran tabungan', 'saldo' => 'Top-up saldo koperasi'];

    public const MAKS_MENUNGGU = 5;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Konfirmasi transfer dari portal';
    }

    public function permission(): string
    {
        return 'portal.transfer';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->milikPortal($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'tujuan' => ['required', Rule::in(array_keys(self::TUJUAN))],
            'tanggal_transfer' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.Carbon::today()->subDays(60)->toDateString()],
            'jumlah_transfer' => ['required', 'integer', 'min:10000', 'max:100000000'],
            'bank_pengirim' => ['nullable', 'string', 'max:60'],
            'nama_pengirim' => ['nullable', 'string', 'max:120'],
            'berkas_path' => ['required', 'string', 'max:255', 'starts_with:bukti-transfer/'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail((int) $input['santri_id']);
        $tujuan = (string) $input['tujuan'];
        $jumlah = (int) $input['jumlah_transfer'];

        if ($tujuan === 'saldo') {
            if (! app(FeatureFlags::class)->enabled('koperasi', $santri->unit_id)) {
                throw ValidationException::withMessages(['tujuan' => 'Saldo koperasi belum aktif di unit ini.']);
            }

            if (TopupRequest::query()->where('santri_id', $santri->id)->where('status', StatusDokumen::Menunggu->value)->count() >= 3) {
                return ActionResult::rejected('Masih ada 3 permintaan top-up menunggu verifikasi.');
            }

            $t = TopupRequest::query()->create([
                'nomor' => Penomoran::berikut('topup_request', 'TU-'.Carbon::today()->format('Ym').'-', 5),
                'santri_id' => $santri->id, 'unit_id' => $santri->unit_id, 'wali_id' => $this->waliPortal($actor)?->id,
                'jumlah' => $jumlah, 'metode' => 'transfer', 'tanggal_transfer' => $input['tanggal_transfer'],
                'bukti_path' => $input['berkas_path'], 'catatan' => ($input['catatan'] ?? null) ?: null, 'status' => StatusDokumen::Menunggu,
            ]);

            return ActionResult::ok(data: ['id' => $t->id, 'nomor' => $t->nomor, 'tujuan' => $tujuan], subject: $t, before: [],
                after: ['nomor' => $t->nomor, 'jumlah' => $jumlah, 'tujuan' => $tujuan, 'sumber' => 'portal'],
                message: 'Top-up '.Rupiah::format($jumlah).' terkirim, menunggu verifikasi.');
        }

        if (BuktiTransfer::query()->withoutGlobalScopes()->where('santri_id', $santri->id)->where('status', StatusBuktiTransfer::Menunggu->value)->count() >= self::MAKS_MENUNGGU) {
            return ActionResult::rejected('Masih ada '.self::MAKS_MENUNGGU.' konfirmasi transfer menunggu verifikasi bendahara.');
        }

        $bukti = BuktiTransfer::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'tujuan' => $tujuan,
            'tanggal_transfer' => $input['tanggal_transfer'],
            'jumlah_transfer' => $jumlah,
            'bank_pengirim' => ($input['bank_pengirim'] ?? null) ?: null,
            'nama_pengirim' => ($input['nama_pengirim'] ?? null) ?: null,
            'berkas_path' => $input['berkas_path'],
            'catatan' => ($input['catatan'] ?? null) ?: null,
            'sumber' => 'wali',
            'status' => StatusBuktiTransfer::Menunggu,
        ]);

        return ActionResult::ok(
            data: ['id' => $bukti->id, 'tujuan' => $tujuan],
            subject: $bukti,
            before: [],
            after: ['santri_id' => $santri->id, 'tujuan' => $tujuan, 'jumlah_transfer' => $jumlah, 'tanggal_transfer' => $input['tanggal_transfer'], 'sumber' => 'portal'],
            message: 'Konfirmasi transfer '.Rupiah::format($jumlah).' terkirim, menunggu verifikasi bendahara.',
        );
    }
}
