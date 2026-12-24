<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusLayanan;
use App\Models\Santri;
use App\Models\SuratKeluar;
use App\Models\SuratTemplate;
use App\Support\Surat\IsiSurat;
use Illuminate\Validation\Rule;

/**
 * Buat/ubah draf surat keluar. Dari templat: kode & isi diambil dari templat lalu penanda santri diisi
 * (surat keterangan santri). Nomor baru diberikan saat terbit. R1.
 *
 * Input: surat_keluar_id?, surat_template_id?, santri_id?, kode?, tanggal, tujuan, perihal?, isi?, penandatangan_nama?, penandatangan_jabatan?, unit_id?
 */
final class BuatSuratKeluar extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat surat keluar';
    }

    public function permission(): string
    {
        return 'surat.keluar';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'))
            && $this->bolehUnitTarget($actor, SuratKeluar::class, self::id($input, 'surat_keluar_id'));
    }

    public function rules(array $input): array
    {
        $tanpaTemplat = ! isset($input['surat_template_id']);

        return [
            'surat_keluar_id' => ['nullable', 'integer', Rule::exists('surat_keluar', 'id')->where('jenis_surat', JenisSurat::Umum->value)],
            'surat_template_id' => ['nullable', 'integer', 'exists:surat_template,id'],
            'santri_id' => ['nullable', 'integer', 'exists:santri,id'],
            'kode' => [$tanpaTemplat ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9.\-]*$/'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'tujuan' => ['required', 'string', 'max:191'],
            'perihal' => [$tanpaTemplat ? 'required' : 'nullable', 'string', 'max:255'],
            'isi' => [$tanpaTemplat ? 'required' : 'nullable', 'string', 'max:20000'],
            'penandatangan_nama' => ['nullable', 'string', 'max:150'],
            'penandatangan_jabatan' => ['nullable', 'string', 'max:150'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function prepare(array $input): array
    {
        if (isset($input['kode']) && is_string($input['kode'])) {
            $input['kode'] = strtoupper(trim($input['kode']));
        }

        return $input;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $templat = isset($input['surat_template_id']) ? SuratTemplate::query()->findOrFail((int) $input['surat_template_id']) : null;
        $santri = isset($input['santri_id']) ? Santri::query()->withoutGlobalScopes()->findOrFail((int) $input['santri_id']) : null;
        $data = [
            'surat_template_id' => $templat?->id, 'santri_id' => $santri?->id, 'tanggal' => $input['tanggal'], 'tujuan' => $input['tujuan'],
            'kode' => $input['kode'] ?? $templat->kode ?? ((string) pengaturan('pondok.kode_surat', '') ?: 'PP'),
            'perihal' => $input['perihal'] ?? $templat->perihal ?? $templat?->nama,
            'isi' => IsiSurat::render((string) ($input['isi'] ?? $templat->isi ?? ''), $santri, (string) $input['tanggal']),
            'penandatangan_nama' => $input['penandatangan_nama'] ?? null, 'penandatangan_jabatan' => $input['penandatangan_jabatan'] ?? null,
            'unit_id' => $input['unit_id'] ?? $santri?->unit_id,
        ];

        if (isset($input['surat_keluar_id'])) {
            $s = SuratKeluar::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['surat_keluar_id']);

            if ($s->status !== StatusLayanan::Draf) {
                return ActionResult::rejected('Surat yang sudah terbit tidak dapat diubah; batalkan lalu buat baru.');
            }

            [$before, $after] = $this->ubahModel($s, $data);

            return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: $before, after: $after, message: 'Draf surat diperbarui.');
        }

        $s = SuratKeluar::query()->create([...$data, 'status' => StatusLayanan::Draf]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: [], after: ['kode' => $s->kode, 'perihal' => $s->perihal, 'santri_id' => $s->santri_id],
            message: 'Draf surat keluar disimpan.');
    }
}
