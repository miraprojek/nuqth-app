<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\SuratCetak;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Support\Surat\AksesSurat;
use Illuminate\Validation\Rule;

/** Catat unduhan surat resmi, cetak gabungan, atau pindaian surat masuk; hak bacanya diperiksa di sini. R1. Input: jenis (surat|cetak|masuk), id */
final class CatatUnduhSurat extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh surat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'id');

        return match ($input['jenis'] ?? null) {
            'surat' => ($s = SuratKeluar::query()->withoutGlobalScope('unit')->find($id)) !== null && (AksesSurat::lihat($actor, $s) || AksesSurat::pemilik($actor, $s)),
            'cetak' => $this->bolehCetak($actor, SuratCetak::query()->find($id)),
            'masuk' => ($m = SuratMasuk::query()->withoutGlobalScope('unit')->find($id)) !== null && AksesSurat::bacaMasuk($actor, $m),
            default => false,
        };
    }

    public function rules(array $input): array
    {
        return ['jenis' => ['required', Rule::in(['surat', 'cetak', 'masuk'])], 'id' => ['required', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(data: $input, before: [], after: ['jenis' => $input['jenis'], 'id' => (int) $input['id']], message: 'Unduhan dicatat.');
    }

    /** Gabungan ditolak bila salah satu suratnya tidak lagi sah, supaya berkas lama tidak beredar sebagai surat berlaku. */
    private function bolehCetak(Actor $actor, ?SuratCetak $c): bool
    {
        if ($c === null) {
            return false;
        }

        $surat = SuratKeluar::query()->withoutGlobalScope('unit')->whereKey($c->surat_ids)->get();

        return $surat->count() === count($c->surat_ids) && $surat->every(fn (SuratKeluar $s): bool => $s->status === StatusLayanan::Disahkan && AksesSurat::lihat($actor, $s));
    }
}
