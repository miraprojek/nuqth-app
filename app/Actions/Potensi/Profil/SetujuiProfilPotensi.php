<?php

namespace App\Actions\Potensi\Profil;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\Semester;
use App\Enums\StatusProfilPotensi;
use App\Models\PotensiProfil;
use App\Support\AksesUnit;
use App\Support\Potensi\AksesPotensi;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** DRAF → DISETUJUI_BK (§B7.7): profil boleh dicetak dan dibaca wali kelas serta wali santri, dan QR `PP.` terbit. Hanya konselor. */
final class SetujuiProfilPotensi extends Action
{
    public function __construct(private readonly VerifikasiDokumenService $verifikasi) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Setujui profil potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $unit = PotensiProfil::query()->withoutGlobalScopes()->whereKey(self::id($input, 'profil_id'))->value('unit_id');

        return $actor->isSystem() || ($actor->can('potensi_bk.profil_setujui') && AksesPotensi::berperan($actor, 'konselor') && ($unit === null || AksesUnit::boleh($actor, $unit)));
    }

    public function rules(array $input): array
    {
        return ['profil_id' => ['required', 'integer', Rule::exists('potensi_profil', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PotensiProfil::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['profil_id']);

        if ($p->disetujui()) {
            return ActionResult::ok(data: ['profil_id' => $p->id], before: [], after: [], warnings: ['Profil ini sudah disetujui.']);
        }

        // Rekomendasi kosong total berarti sumbernya baru ditarik; profil seperti itu harus disusun ulang dulu.
        if (! isset($p->ringkasan['rekomendasi'])) {
            throw ValidationException::withMessages(['profil_id' => 'Sebagian sumber profil ditarik. Susun ulang profil sebelum menyetujuinya.']);
        }

        $santri = $p->santri;
        $unit = $p->unit;
        $semester = $p->semester === Semester::Ganjil ? 'Ganjil' : 'Genap';
        $dok = $this->verifikasi->terbitkan([
            'jenis' => JenisDokumenVerifikasi::ProfilPotensi, 'unit_id' => $p->unit_id, 'subjek_type' => 'santri', 'subjek_id' => $santri->id,
            'periode_label' => "{$p->tahunAjaran->nama} {$semester} · {$unit->kode} · Profil {$p->id}",
            'tahun_semester' => substr($p->tahunAjaran->nama, 0, 4).'-'.$p->semester->value, 'final' => true,
            'payload' => ['profil' => $p->id, 'santri' => $santri->id, 'sumber' => $p->ringkasan['sumber'] ?? [], 'disetujui' => now()->toDateTimeString()],
            'metadata' => ['lembaga' => $unit->nama, 'pemilik' => VerifikasiDokumenService::samarkanNama($santri->nama), 'nis' => VerifikasiDokumenService::samarkanNis($santri->nis), 'cakupan' => 'Profil Potensi Terpadu'],
        ], $actor->userId);
        $p->update(['status' => StatusProfilPotensi::DisetujuiBk, 'disetujui_oleh' => $actor->userId, 'disetujui_at' => now(), 'dokumen_verifikasi_id' => $dok->id]);

        return ActionResult::ok(data: ['profil_id' => $p->id, 'kode' => $dok->kode], subject: $p, before: ['status' => StatusProfilPotensi::Draf->value], after: ['status' => $p->status->value],
            message: "Profil {$santri->nama} disetujui dan siap dicetak.");
    }
}
