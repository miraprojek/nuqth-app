<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\SuratKeluar;
use App\Support\Surat\AksesSurat;

/**
 * Buat draf pengganti surat sah. Surat lama tetap berlaku sampai penggantinya disahkan orang lain, lalu berstatus diganti (D-226). R2.
 * Izinnya `kelola`: bila pengesah yang membuat pengganti, ia tidak bisa lagi mengesahkannya. Input: surat_keluar_id, alasan
 */
final class GantiSurat extends Action
{
    use MengelolaSuratResmi;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ganti surat resmi';
    }

    public function permission(): string
    {
        return 'surat_resmi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return parent::authorize($actor, $input) && ($s === null || AksesSurat::kelola($actor, $s->unit_id));
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => self::aturanId(), 'alasan' => ['required', 'string', 'min:10', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = self::kunci((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Disahkan) {
            return ActionResult::rejected('Hanya surat yang sah yang bisa diganti.');
        }

        if (SuratKeluar::query()->withoutGlobalScope('unit')->where('menggantikan_id', $s->id)->whereIn('status', [StatusLayanan::Draf->value, StatusLayanan::Diajukan->value])->exists()) {
            return ActionResult::rejected('Draf pengganti surat ini sudah ada.');
        }

        $baru = SuratKeluar::query()->create([
            ...$s->only(['jenis_surat', 'kunci_penerbit', 'unit_id', 'kode', 'masa_khidmat_id', 'induk_id', 'pegawai_id', 'santri_id', 'surat_template_id', 'tujuan', 'perihal', 'isi', 'isi_json', 'koreksi_hijriah',
                'penandatangan_pegawai_id', 'penandatangan_nama', 'penandatangan_jabatan', 'penandatangan_nomor']),
            'tanggal' => now()->toDateString(), 'menggantikan_id' => $s->id, 'alasan_ganti' => $input['alasan'], 'status' => StatusLayanan::Draf,
        ]);

        return ActionResult::ok(data: ['id' => $baru->id], subject: $baru, before: [], after: ['menggantikan' => $s->nomor, 'alasan' => $input['alasan']], message: "Draf pengganti {$s->nomor} dibuat. Surat lama berlaku sampai penggantinya sah.");
    }
}
