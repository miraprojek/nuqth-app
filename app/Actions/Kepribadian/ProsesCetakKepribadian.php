<?php

namespace App\Actions\Kepribadian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusCetak;
use App\Enums\StatusLaporanKepribadian;
use App\Models\LaporanKepribadian;
use App\Models\LaporanKepribadianCetak;
use App\Support\Dokumen\DokumenKepribadian;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** Membuat PDF satu kelas dari antrean (Actor sistem). Kegagalan dicatat di barisnya, tidak membatalkan transaksi. R1. */
final class ProsesCetakKepribadian extends Action
{
    public function __construct(private readonly DokumenKepribadian $dokumen) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Proses cetak laporan kepribadian';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem();
    }

    public function rules(array $input): array
    {
        return ['cetak_id' => ['required', 'integer', Rule::exists('laporan_kepribadian_cetak', 'id')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $c = LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->findOrFail($input['cetak_id']);

        if ($c->status === StatusCetak::Selesai) {
            return ActionResult::ok(data: ['path' => $c->path], before: [], after: []);
        }

        $mulai = microtime(true);
        $c->fill(['status' => StatusCetak::Proses, 'mulai_pada' => now(), 'galat' => null])->save();

        try {
            $laporan = LaporanKepribadian::query()->withoutGlobalScope('unit')->with(['santri', 'verifikasi'])->where('kelas_id', $c->kelas_id)->where('semester', $c->semester)
                ->where('status', StatusLaporanKepribadian::Terbit->value)->get()->sortBy(fn (LaporanKepribadian $l): string => $l->santri->nama)->values();
            $path = sprintf('kepribadian/laporan-%s-s%d-%d.pdf', str($c->kelas->nama)->slug(), $c->semester->value, $c->id);
            Storage::disk('local')->put($path, $this->dokumen->laporan(...$laporan->all()));
            $c->fill(['status' => StatusCetak::Selesai, 'path' => $path, 'jumlah' => $laporan->count()]);
        } catch (Throwable $e) {
            Log::error('Cetak laporan kepribadian gagal', ['cetak_id' => $c->id, 'galat' => $e->getMessage()]);
            $c->fill(['status' => StatusCetak::Gagal, 'galat' => mb_substr($e->getMessage(), 0, 500)]);
        }

        $c->fill(['durasi_ms' => (int) round((microtime(true) - $mulai) * 1000), 'selesai_pada' => now()])->save();

        return ActionResult::ok(
            data: ['status' => $c->status->value, 'path' => $c->path], subject: $c, before: ['status' => StatusCetak::Antre->value], after: ['status' => $c->status->value, 'durasi_ms' => $c->durasi_ms],
            warnings: $c->status === StatusCetak::Gagal ? ['Cetak gagal: '.$c->galat] : [], message: $c->status === StatusCetak::Selesai ? 'PDF laporan selesai dibuat.' : 'PDF laporan gagal dibuat.',
        );
    }
}
