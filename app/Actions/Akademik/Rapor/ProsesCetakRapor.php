<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusCetak;
use App\Models\Kelas;
use App\Models\RaporCetak;
use App\Support\Dokumen\DokumenAkademik;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Membuat PDF rapor kelas dari antrean (dipanggil CetakRaporKelasJob dengan Actor sistem). Kegagalan
 * dicatat di rapor_cetak (status gagal + galat) tanpa membatalkan transaksi. R1.
 */
final class ProsesCetakRapor extends Action
{
    public const DISK = 'local';

    public function __construct(private readonly DokumenAkademik $dokumen) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Proses cetak rapor';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem();
    }

    public function rules(array $input): array
    {
        return ['rapor_cetak_id' => ['required', 'integer', Rule::exists('rapor_cetak', 'id')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $cetak = RaporCetak::query()->findOrFail($input['rapor_cetak_id']);

        if ($cetak->status === StatusCetak::Selesai) {
            return ActionResult::ok(data: ['path' => $cetak->path], before: [], after: []);
        }

        $mulai = microtime(true);
        $cetak->fill(['status' => StatusCetak::Proses, 'mulai_pada' => now(), 'galat' => null])->save();

        try {
            $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($cetak->kelas_id);
            $pdf = $this->dokumen->raporKelas($kelas, $cetak->semester);
            $path = sprintf('rapor/%d/rapor-%s-s%d-%d.pdf', $kelas->tahun_ajaran_id, str($kelas->nama)->slug(), $cetak->semester->value, $cetak->id);
            Storage::disk(self::DISK)->put($path, $pdf);

            $cetak->fill([
                'status' => StatusCetak::Selesai,
                'path' => $path,
                'durasi_ms' => (int) round((microtime(true) - $mulai) * 1000),
                'selesai_pada' => now(),
            ])->save();
        } catch (Throwable $e) {
            Log::error('Cetak rapor gagal', ['rapor_cetak_id' => $cetak->id, 'galat' => $e->getMessage()]);
            $cetak->fill([
                'status' => StatusCetak::Gagal,
                'galat' => mb_substr($e->getMessage(), 0, 500),
                'durasi_ms' => (int) round((microtime(true) - $mulai) * 1000),
                'selesai_pada' => now(),
            ])->save();
        }

        return ActionResult::ok(
            data: ['status' => $cetak->status->value, 'path' => $cetak->path, 'durasi_ms' => $cetak->durasi_ms],
            subject: $cetak,
            before: ['status' => StatusCetak::Antre->value],
            after: ['status' => $cetak->status->value, 'durasi_ms' => $cetak->durasi_ms],
            warnings: $cetak->status === StatusCetak::Gagal ? ['Cetak gagal: '.$cetak->galat] : [],
            message: $cetak->status === StatusCetak::Selesai ? 'PDF rapor selesai dibuat.' : 'PDF rapor gagal dibuat.',
        );
    }
}
