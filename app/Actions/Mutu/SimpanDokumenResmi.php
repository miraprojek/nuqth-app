<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\DokumenResmi;
use App\Mutu\Bidang;

/** Arsip dokumen resmi (SK, kebijakan, pedoman, laporan) berisi teks untuk pencarian teks penuh (SPEC §6.9). R1. */
final class SimpanDokumenResmi extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan dokumen resmi';
    }

    public function permission(): string
    {
        return 'mutu.dokumen';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input)
            && $this->bolehUnitTarget($actor, DokumenResmi::class, self::id($input, 'dokumen_resmi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'dokumen_resmi_id' => ['nullable', 'integer', 'exists:dokumen_resmi,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'jenis' => ['required', 'in:'.implode(',', array_keys(Bidang::JENIS_DOKUMEN))],
            'nomor' => ['nullable', 'string', 'max:100'],
            'judul' => ['required', 'string', 'max:191'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'isi_teks' => ['nullable', 'string', 'max:60000'],
            'kata_kunci' => ['nullable', 'string', 'max:255'],
            'berkas' => ['nullable', 'string', 'max:255'],
            'rahasia' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $data = array_intersect_key($input, array_flip(['unit_id', 'jenis', 'nomor', 'judul', 'tanggal', 'isi_teks', 'kata_kunci', 'berkas']));
        $data['rahasia'] = (bool) ($input['rahasia'] ?? false);

        if (isset($input['dokumen_resmi_id'])) {
            $d = DokumenResmi::query()->findOrFail((int) $input['dokumen_resmi_id']);
            [$before, $after] = $this->ubahModel($d, $data);
            unset($before['isi_teks'], $after['isi_teks']);

            return ActionResult::ok(data: ['id' => $d->id], subject: $d, before: $before, after: $after, message: 'Dokumen diperbarui.');
        }

        $d = DokumenResmi::query()->create($data);

        return ActionResult::ok(data: ['id' => $d->id], subject: $d, before: [], after: ['judul' => $d->judul, 'jenis' => $d->jenis], message: 'Dokumen "'.$d->judul.'" diarsipkan.');
    }
}
