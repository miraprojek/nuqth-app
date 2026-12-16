<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AkreditasiBukti;
use App\Models\AkreditasiButir;
use Illuminate\Validation\Rule;

/** Lampirkan bukti ke butir akreditasi: dokumen resmi dari arsip dan/atau tautan (feature flag `akreditasi`). R1. */
final class LampirkanBuktiAkreditasi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Lampirkan bukti akreditasi';
    }

    public function permission(): string
    {
        return 'mutu.akreditasi';
    }

    public function feature(): string
    {
        return 'akreditasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, AkreditasiButir::class, self::id($input, 'akreditasi_butir_id'));
    }

    public function rules(array $input): array
    {
        return [
            'akreditasi_butir_id' => ['required', 'integer', Rule::exists('akreditasi_butir', 'id')->whereNull('deleted_at')],
            'dokumen_resmi_id' => ['nullable', 'integer', Rule::exists('dokumen_resmi', 'id')->whereNull('deleted_at'), 'required_without:tautan'],
            'tautan' => ['nullable', 'url', 'max:255', 'required_without:dokumen_resmi_id'],
            'keterangan' => ['required', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $b = AkreditasiBukti::query()->create(array_intersect_key($input, array_flip(['akreditasi_butir_id', 'dokumen_resmi_id', 'tautan', 'keterangan'])));

        return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: [], after: ['keterangan' => $b->keterangan], message: 'Bukti dilampirkan.');
    }
}
