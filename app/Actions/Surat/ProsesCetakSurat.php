<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusCetak;
use App\Enums\StatusLayanan;
use App\Models\SuratCetak;
use App\Models\SuratKeluar;
use App\Support\Surat\DokumenSurat;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** Membuat PDF gabungan dari antrean (Actor sistem). Kegagalan dicatat di barisnya, tidak membatalkan transaksi. R1. */
final class ProsesCetakSurat extends Action
{
    public function __construct(private readonly DokumenSurat $dokumen) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Proses cetak surat massal';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem();
    }

    public function rules(array $input): array
    {
        return ['cetak_id' => ['required', 'integer', Rule::exists('surat_cetak', 'id')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $c = SuratCetak::query()->findOrFail($input['cetak_id']);

        if ($c->status === StatusCetak::Selesai) {
            return ActionResult::ok(data: ['path' => $c->path], before: [], after: []);
        }

        $mulai = microtime(true);
        $c->fill(['status' => StatusCetak::Proses, 'mulai_pada' => now(), 'galat' => null])->save();

        try {
            $urutan = array_flip($c->surat_ids);
            $surat = SuratKeluar::query()->withoutGlobalScope('unit')->with('verifikasi')->whereKey($c->surat_ids)->where('status', StatusLayanan::Disahkan->value)->get()
                ->sortBy(fn (SuratKeluar $s): int => $urutan[$s->id])->values();
            $path = "surat-cetak/surat-{$c->id}.pdf";
            Storage::disk('local')->put($path, $this->dokumen->pdf(...$surat->all()));
            $c->fill(['status' => StatusCetak::Selesai, 'path' => $path, 'surat_ids' => $surat->modelKeys(), 'jumlah' => $surat->count()]);
        } catch (Throwable $e) {
            Log::error('Cetak surat gagal', ['cetak_id' => $c->id, 'galat' => $e->getMessage()]);
            $c->fill(['status' => StatusCetak::Gagal, 'galat' => mb_substr($e->getMessage(), 0, 500)]);
        }

        $c->fill(['durasi_ms' => (int) round((microtime(true) - $mulai) * 1000), 'selesai_pada' => now()])->save();

        return ActionResult::ok(
            data: ['status' => $c->status->value, 'path' => $c->path], subject: $c, before: ['status' => StatusCetak::Antre->value], after: ['status' => $c->status->value, 'durasi_ms' => $c->durasi_ms],
            warnings: $c->status === StatusCetak::Gagal ? ['Cetak gagal: '.$c->galat] : [], message: $c->status === StatusCetak::Selesai ? 'PDF surat selesai dibuat.' : 'PDF surat gagal dibuat.',
        );
    }
}
