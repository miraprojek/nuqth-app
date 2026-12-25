<?php

namespace App\Actions\Komunikasi\Evoting;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Evoting;
use App\Models\EvotingPemilih;
use App\Models\EvotingSuara;

/**
 * Tutup & hitung: rekap suara per kandidat disimpan, kunci rahasia & kode kartu pemilih dihapus permanen
 * (anonimitas final, D-098). R2. Input: evoting_id
 */
final class TutupEvoting extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Tutup & hitung e-voting';
    }

    public function permission(): string
    {
        return 'evoting.kelola';
    }

    public function feature(): string
    {
        return 'evoting';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Evoting::class, self::id($input, 'evoting_id'));
    }

    public function rules(array $input): array
    {
        return ['evoting_id' => ['required', 'integer', 'exists:evoting,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $e = Evoting::query()->with('kandidat')->lockForUpdate()->findOrFail((int) $input['evoting_id']);

        if ($e->status !== StatusLayanan::Dibuka) {
            return ActionResult::rejected('Pemilihan tidak sedang dibuka.');
        }

        $suara = EvotingSuara::query()->where('evoting_id', $e->id)->selectRaw('evoting_kandidat_id, count(*) as n')
            ->groupBy('evoting_kandidat_id')->pluck('n', 'evoting_kandidat_id');
        $pemilih = EvotingPemilih::query()->where('evoting_id', $e->id)->count();
        $hasil = [
            'kandidat' => $e->kandidat->sortBy('nomor_urut')->map(fn ($k): array => ['id' => $k->id, 'nomor_urut' => $k->nomor_urut, 'nama' => $k->nama,
                'suara' => (int) ($suara[$k->id] ?? 0)])->values()->all(),
            'total_suara' => (int) $suara->sum(), 'total_pemilih' => $pemilih,
        ];

        EvotingPemilih::query()->where('evoting_id', $e->id)->update(['kode' => null, 'kode_hash' => null]);
        $e->forceFill(['status' => StatusLayanan::Dihitung, 'hasil' => $hasil, 'rahasia' => null, 'dihitung_pada' => now(), 'selesai' => $e->selesai ?? now()])->save();

        return ActionResult::ok(data: $hasil, subject: $e, before: ['status' => 'dibuka'], after: ['status' => 'dihitung', 'total_suara' => $hasil['total_suara']],
            message: "Pemilihan ditutup: {$hasil['total_suara']} dari {$pemilih} pemilih memberi suara.");
    }
}
