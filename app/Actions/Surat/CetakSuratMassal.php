<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Enums\StatusCetak;
use App\Enums\StatusLayanan;
use App\Jobs\CetakSuratJob;
use App\Models\SuratCetak;
use App\Models\SuratKeluar;
use App\Support\Surat\AksesSurat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gabungkan banyak surat sah dalam satu PDF. Lebih dari 10 surat dibuat lewat antrean. R1. Input: surat_ids */
final class CetakSuratMassal extends Action
{
    public const BATAS_LANGSUNG = 10;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak surat massal';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $ids = array_filter((array) ($input['surat_ids'] ?? []), is_numeric(...));

        return SuratKeluar::query()->withoutGlobalScope('unit')->whereKey($ids)->get()->every(fn (SuratKeluar $s): bool => AksesSurat::lihat($actor, $s));
    }

    public function rules(array $input): array
    {
        return [
            'surat_ids' => ['required', 'array', 'min:1', 'max:100'],
            'surat_ids.*' => ['integer', 'distinct', Rule::exists('surat_keluar', 'id')->whereNull('deleted_at')->whereNot('jenis_surat', JenisSurat::Umum->value)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $surat = SuratKeluar::query()->withoutGlobalScope('unit')->whereKey($input['surat_ids'])->where('status', StatusLayanan::Disahkan->value)
            ->orderBy('unit_id')->orderBy('jenis_surat')->orderBy('tahun')->orderBy('urut')->get();

        if ($surat->isEmpty()) {
            return ActionResult::rejected('Tidak ada surat sah di pilihan Anda.');
        }

        $unit = $surat->pluck('unit_id')->unique();
        $cetak = SuratCetak::query()->create(['unit_id' => $unit->count() === 1 ? $unit->first() : null, 'surat_ids' => $surat->modelKeys(), 'status' => StatusCetak::Antre, 'jumlah' => $surat->count()]);
        $langsung = $surat->count() <= self::BATAS_LANGSUNG;
        DB::afterCommit(fn () => $langsung ? CetakSuratJob::dispatchSync($cetak->id) : CetakSuratJob::dispatch($cetak->id));
        $lewat = count($input['surat_ids']) - $surat->count();

        return ActionResult::ok(data: ['cetak_id' => $cetak->id], subject: $cetak, before: [], after: ['jumlah' => $surat->count()],
            message: $surat->count().' surat '.($langsung ? 'selesai digabung.' : 'masuk antrean cetak.').($lewat > 0 ? " {$lewat} surat yang belum atau tidak lagi sah dilewati." : ''));
    }
}
