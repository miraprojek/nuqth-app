<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusMasaKhidmat;
use App\Enums\StatusPenugasan;
use App\Models\Divisi;
use App\Models\MasaKhidmat;
use App\Models\PenugasanPengurus;
use App\Models\SopSasaran;
use App\Models\StrukturOrganisasi;
use Illuminate\Validation\Rule;

/** Arsipkan (soft delete) divisi atau jabatan yang tidak dipakai lagi; yang masih dipakai ditolak dan riwayat tetap tersimpan (D-219). R1. */
final class ArsipkanOrganisasi extends Action
{
    use CakupanUnit;

    private const MODEL = ['divisi' => Divisi::class, 'jabatan' => StrukturOrganisasi::class];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Arsipkan divisi atau jabatan';
    }

    public function permission(): string
    {
        return 'organisasi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $model = self::MODEL[$input['jenis'] ?? ''] ?? null;

        return parent::authorize($actor, $input) && ($model === null || $this->bolehUnitTarget($actor, $model, self::id($input, 'id')));
    }

    public function rules(array $input): array
    {
        return ['jenis' => ['required', Rule::in(array_keys(self::MODEL))], 'id' => ['required', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = (int) $input['id'];
        $divisi = $input['jenis'] === 'divisi';
        $m = $divisi ? Divisi::query()->lockForUpdate()->findOrFail($id) : StrukturOrganisasi::query()->lockForUpdate()->findOrFail($id);
        $nama = $m instanceof Divisi ? $m->nama : $m->jabatan;

        $dipakai = match (true) {
            SopSasaran::query()->where($divisi ? 'divisi_id' : 'struktur_organisasi_id', $id)->exists() => 'masih menjadi sasaran SOP',
            $divisi => StrukturOrganisasi::query()->withoutGlobalScope('unit')->where('divisi_id', $id)->exists() ? 'masih memiliki jabatan' : null,
            StrukturOrganisasi::query()->withoutGlobalScope('unit')->where('atasan_id', $id)->exists() => 'masih menjadi atasan jabatan lain',
            PenugasanPengurus::query()->withoutGlobalScope('unit')->where('struktur_organisasi_id', $id)->where('status', StatusPenugasan::Aktif->value)
                ->whereIn('masa_khidmat_id', MasaKhidmat::query()->withoutGlobalScope('unit')->where('status', '!=', StatusMasaKhidmat::Selesai->value)->select('id'))->exists() => 'masih dijabat',
            default => null,
        };

        if ($dipakai !== null) {
            return ActionResult::rejected("{$nama} {$dipakai}, jadi belum bisa diarsipkan.");
        }

        $m->delete();

        return ActionResult::ok(data: ['id' => $id], subject: $m, before: ['nama' => $nama], after: ['diarsipkan' => true], message: "{$nama} diarsipkan.");
    }
}
