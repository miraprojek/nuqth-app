<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusHapusData;
use App\Models\PermintaanHapusData;
use App\Support\Keuangan\Penomoran;
use Illuminate\Validation\Rule;

/**
 * Permintaan hapus data dari halaman publik /hapus-data (SPEC §11, §14). Tanpa akun (Actor::publik); hanya mencatat
 * permintaan — penghapusan data santri/nilai/keuangan tidak pernah otomatis. R1.
 *
 * Input: nama, kontak, hubungan, alasan
 */
final class AjukanHapusData extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan permintaan hapus data';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return true;
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['required', 'string', 'max:120'],
            'kontak' => ['required', 'string', 'max:120'],
            'hubungan' => ['required', Rule::in(array_keys(PermintaanHapusData::HUBUNGAN))],
            'alasan' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PermintaanHapusData::query()->create([
            'nomor' => Penomoran::berikut('permintaan_hapus_data', 'HD-'.now()->format('Ym').'-', 4),
            'nama' => $input['nama'], 'kontak' => $input['kontak'], 'hubungan' => $input['hubungan'], 'alasan' => $input['alasan'],
            'status' => StatusHapusData::Baru,
        ]);

        return ActionResult::ok(data: ['nomor' => $p->nomor], subject: $p, before: [], after: ['nomor' => $p->nomor, 'hubungan' => $p->hubungan],
            message: "Permintaan {$p->nomor} diterima. Panitia privasi akan menghubungi Anda.");
    }
}
