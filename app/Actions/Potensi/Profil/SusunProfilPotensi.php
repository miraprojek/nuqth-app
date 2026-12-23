<?php

namespace App\Actions\Potensi\Profil;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusProfilPotensi;
use App\Models\PotensiProfil;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Support\AksesUnit;
use App\Support\Potensi\PenyusunProfil;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Susun (atau susun ulang) profil terpadu satu santri. Hasilnya selalu DRAF; profil yang sudah disetujui kehilangan QR-nya sampai disetujui lagi. */
final class SusunProfilPotensi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Susun profil potensi';
    }

    public function permission(): string
    {
        return 'potensi_bk.profil_susun';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unit = TahunAjaran::query()->withoutGlobalScopes()->whereKey(self::id($input, 'tahun_ajaran_id'))->value('unit_id');

        return parent::authorize($actor, $input) && ($unit === null || AksesUnit::boleh($actor, $unit));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'tahun_ajaran_id' => ['required', 'integer', Rule::exists('tahun_ajaran', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['santri_id']);
        $ta = TahunAjaran::query()->withoutGlobalScopes()->findOrFail($input['tahun_ajaran_id']);

        if (! PenyusunProfil::santriUnit($santri->id, $ta->unit_id)) {
            throw ValidationException::withMessages(['santri_id' => istilah('santri').' ini bukan anggota unit tahun ajaran tersebut.']);
        }

        ['hasil' => $hasil, 'iq' => $iq] = PenyusunProfil::sumber($santri->id, $ta);

        if ($hasil === []) {
            throw ValidationException::withMessages(['santri_id' => 'Belum ada hasil asesmen yang bisa disusun pada tahun ajaran ini.']);
        }

        // Kunci unik mencakup baris terhapus, jadi baris lama dipakai lagi.
        $p = PotensiProfil::query()->withoutGlobalScope('unit')->withTrashed()->firstOrNew(['unit_id' => $ta->unit_id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $ta->id, 'semester' => $input['semester']]);
        $before = $p->exists ? ['status' => $p->status->value] : [];

        if ($p->dokumen_verifikasi_id !== null) {
            PersetujuanPotensi::cabutQr([$p->dokumen_verifikasi_id], $actor->userId, 'Profil disusun ulang');
        }

        $p->fill([
            ...PenyusunProfil::isi($santri, $ta->unit_id, $hasil, $iq),
            'hasil_km_id' => ($hasil['KM'] ?? null)?->id, 'hasil_eq_id' => ($hasil['EQ'] ?? null)?->id, 'hasil_sq_id' => ($hasil['SQ'] ?? null)?->id, 'hasil_penalaran_id' => ($hasil['PENALARAN'] ?? null)?->id,
            'iq_eksternal_id' => $iq?->id, 'status' => StatusProfilPotensi::Draf, 'disetujui_oleh' => null, 'disetujui_at' => null, 'dokumen_verifikasi_id' => null,
        ]);
        $p->setAttribute($p->getDeletedAtColumn(), null);
        $p->save();
        $sumber = [...array_keys($hasil), ...($iq === null ? [] : ['IQ'])];

        return ActionResult::ok(data: ['profil_id' => $p->id, 'sumber' => $sumber], subject: $p, before: $before, after: ['status' => $p->status->value, 'sumber' => $sumber],
            message: "Draf profil {$santri->nama} tersusun dari ".implode(', ', $sumber).'.');
    }
}
