<?php

namespace App\Actions\Potensi\Iq;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use Illuminate\Validation\Rule;

/** Catat satu hasil IQ dari psikolog beserta PDF laporan aslinya. Belum masuk profil sebelum diverifikasi BK. */
final class InputIqEksternal extends Action
{
    use MenyimpanIq;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Input hasil IQ dari psikolog';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $this->bolehInput($actor, Santri::query()->withoutGlobalScopes()->whereKey(self::id($input, 'santri_id'))->value('unit_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'lampiran_path' => ['required', 'string', 'max:255'],
            ...self::aturan(),
            'aspek_iq' => ['nullable', 'array', 'max:30'],
            'aspek_iq.*.nama' => ['required', 'string', 'max:100'],
            'aspek_iq.*.nilai' => ['required', 'string', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['santri_id']);
        $iq = $this->simpanIq($actor, $santri, $input, $input['lampiran_path']);

        return ActionResult::ok(data: ['iq_id' => $iq->id], subject: $iq, before: [], after: ['santri_id' => $santri->id, 'tanggal_tes' => $iq->tanggal_tes->toDateString(), 'alat_tes' => $iq->alat_tes],
            message: 'Hasil psikolog tersimpan terenkripsi dan menunggu verifikasi BK.');
    }
}
