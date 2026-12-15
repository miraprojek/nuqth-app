<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusBuktiTransfer;
use App\Models\BuktiTransfer;
use App\Models\Santri;
use Illuminate\Validation\Rule;

/**
 * Catat bukti transfer manual yang diterima (dari petugas, atau kelak dari portal wali) untuk diverifikasi
 * bendahara (SPEC §6.11). Belum menyentuh jurnal. R1.
 *
 * Input: santri_id, tanggal_transfer, jumlah_transfer, bank_pengirim?, nama_pengirim?, berkas_path?, catatan?, sumber?
 */
final class CatatBuktiTransfer extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat bukti transfer';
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
            'tanggal_transfer' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'jumlah_transfer' => ['required', 'integer', 'min:1'],
            'bank_pengirim' => ['nullable', 'string', 'max:60'],
            'nama_pengirim' => ['nullable', 'string', 'max:120'],
            'berkas_path' => ['nullable', 'string', 'max:255'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'sumber' => ['nullable', Rule::in(['petugas', 'wali'])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);

        $bukti = BuktiTransfer::query()->create([
            'unit_id' => $santri->unit_id,
            'santri_id' => $santri->id,
            'tanggal_transfer' => $input['tanggal_transfer'],
            'jumlah_transfer' => (int) $input['jumlah_transfer'],
            'bank_pengirim' => $input['bank_pengirim'] ?? null,
            'nama_pengirim' => $input['nama_pengirim'] ?? null,
            'berkas_path' => $input['berkas_path'] ?? null,
            'catatan' => $input['catatan'] ?? null,
            'sumber' => $input['sumber'] ?? 'petugas',
            'status' => StatusBuktiTransfer::Menunggu,
        ]);

        return ActionResult::ok(
            data: ['id' => $bukti->id],
            subject: $bukti,
            before: [],
            after: ['santri_id' => $santri->id, 'jumlah_transfer' => $bukti->jumlah_transfer, 'tanggal_transfer' => $input['tanggal_transfer']],
            message: 'Bukti transfer dicatat dan menunggu verifikasi bendahara.',
        );
    }
}
