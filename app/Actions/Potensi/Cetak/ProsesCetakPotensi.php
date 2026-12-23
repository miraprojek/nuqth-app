<?php

namespace App\Actions\Potensi\Cetak;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusCetak;
use App\Models\PotensiCetak;
use App\Models\PotensiHasil;
use App\Support\Dokumen\DokumenPotensi;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** Membuat PDF massal dari antrean (Actor sistem). Kegagalan dicatat di `potensi_cetak`, tidak membatalkan transaksi. R1. */
final class ProsesCetakPotensi extends Action
{
    public const DISK = 'local';

    public function __construct(private readonly DokumenPotensi $dokumen) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Proses cetak laporan potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->isSystem();
    }

    public function rules(array $input): array
    {
        return ['potensi_cetak_id' => ['required', 'integer', Rule::exists('potensi_cetak', 'id')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $cetak = PotensiCetak::query()->withoutGlobalScope('unit')->findOrFail($input['potensi_cetak_id']);

        if ($cetak->status === StatusCetak::Selesai) {
            return ActionResult::ok(data: ['path' => $cetak->path], before: [], after: []);
        }

        $mulai = microtime(true);
        $cetak->fill(['status' => StatusCetak::Proses, 'mulai_pada' => now(), 'galat' => null])->save();

        try {
            $hasil = PotensiHasil::query()->withoutGlobalScope('unit')->with(['santri', 'kelas.waliKelas.user', 'sesi.unit', 'sesi.tahunAjaran', 'instrumen', 'verifikasi'])->diri()
                ->where('sesi_id', $cetak->sesi_id)->rombel([$cetak->kelas_id])->whereNotNull('dokumen_verifikasi_id')->get()->sortBy(fn (PotensiHasil $h): string => $h->santri->nama)->values();
            $path = sprintf('potensi/%d/laporan-km-%s-%d.pdf', $cetak->sesi_id, str($cetak->kelas->nama)->slug(), $cetak->id);
            Storage::disk(self::DISK)->put($path, $this->dokumen->individu(...$hasil->all()));
            $cetak->fill(['status' => StatusCetak::Selesai, 'path' => $path, 'jumlah' => $hasil->count()]);
        } catch (Throwable $e) {
            Log::error('Cetak potensi gagal', ['potensi_cetak_id' => $cetak->id, 'galat' => $e->getMessage()]);
            $cetak->fill(['status' => StatusCetak::Gagal, 'galat' => mb_substr($e->getMessage(), 0, 500)]);
        }

        $cetak->fill(['durasi_ms' => (int) round((microtime(true) - $mulai) * 1000), 'selesai_pada' => now()])->save();

        return ActionResult::ok(
            data: ['status' => $cetak->status->value, 'path' => $cetak->path], subject: $cetak,
            before: ['status' => StatusCetak::Antre->value], after: ['status' => $cetak->status->value, 'durasi_ms' => $cetak->durasi_ms],
            warnings: $cetak->status === StatusCetak::Gagal ? ['Cetak gagal: '.$cetak->galat] : [],
            message: $cetak->status === StatusCetak::Selesai ? 'PDF laporan selesai dibuat.' : 'PDF laporan gagal dibuat.',
        );
    }
}
