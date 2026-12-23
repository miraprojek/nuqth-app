<?php

namespace App\Actions\Potensi\Profil;

use App\Actions\Action;
use App\Actions\Potensi\Iq\BukaIqEksternal;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiProfil;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PenyusunProfil;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membuka profil terpadu di layar atau sebagai PDF. Setiap pembacaan tercatat `potensi.profil.view` (§B8), dan isinya sudah disaring menurut pembacanya.
 * Angka IQ hanya diambil bila diminta (`iq`) dan pembacanya berhak; pembukaannya tercatat sendiri sebagai `potensi.iq.view`.
 */
final class BukaProfilPotensi extends Action
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function key(): string
    {
        return 'potensi.profil.view';
    }

    public function title(): string
    {
        return 'Buka profil potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'profil_id');
        $p = $id === null ? null : PotensiProfil::query()->withoutGlobalScope('unit')->find($id);

        if ($p === null || $actor->isAgent()) {
            return false;
        }

        return (($actor->isSystem() || $actor->can('potensi.view')) && AksesPotensi::profil($actor)->whereKey($id)->exists())
            || ($p->disetujui() && AksesPotensi::waliDari($actor, $p->santri_id));
    }

    public function rules(array $input): array
    {
        return [
            'profil_id' => ['required', 'integer', Rule::exists('potensi_profil', 'id')->whereNull('deleted_at')],
            'cetak' => ['sometimes', 'boolean'],
            'iq' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PotensiProfil::query()->withoutGlobalScope('unit')->with(['santri', 'unit', 'tahunAjaran', 'penyetuju', 'verifikasi'])->findOrFail($input['profil_id']);
        $cetak = $input['cetak'] ?? false;

        if ($cetak && ! $p->disetujui()) {
            throw ValidationException::withMessages(['profil_id' => 'Profil ini masih draf. Cetak resmi menunggu persetujuan BK.']);
        }

        $isi = PenyusunProfil::untukPembaca($p, $actor);
        $iq = ($input['iq'] ?? false) && $isi['iq_angka']
            ? $this->runner->run(app(BukaIqEksternal::class), $actor, ['iq_id' => $p->iq_eksternal_id, 'keperluan' => $cetak ? 'cetak profil' : 'buka profil'])->data : null;

        return ActionResult::ok(data: ['profil' => $p, 'isi' => $isi, 'iq' => $iq], subject: $p, before: [],
            after: ['santri_id' => $p->santri_id, 'cetak' => $cetak, 'status' => $p->status->value], message: 'Pembukaan profil tercatat.');
    }
}
