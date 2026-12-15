<?php

namespace App\Filament\Resources\Tugas\Pages;

use App\Actions\Akademik\Tugas\NilaiTugas;
use App\Filament\Resources\Tugas\TugasResource;
use App\Filament\Support\Aksi;
use App\Models\MapelKelas;
use App\Models\Tugas;
use App\Models\TugasKumpul;
use App\Queries\Akademik\LembarNilai;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/** Catat pengumpulan & nilai tugas per santri dalam satu lembar (ustadz). */
class NilaiTugasPage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TugasResource::class;

    protected string $view = 'filament.pages.akademik.nilai-tugas';

    /** @var array<int, array{kumpul: bool, nilai: string|null, umpan_balik: string|null}> */
    public array $baris = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->muat();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Nilai tugas: '.$this->tugas()->judul;
    }

    private function tugas(): Tugas
    {
        /** @var Tugas $t */
        $t = $this->getRecord();

        return $t;
    }

    private function muat(): void
    {
        $tugas = $this->tugas();
        $mk = MapelKelas::query()->findOrFail($tugas->mapel_kelas_id);
        $kumpul = TugasKumpul::query()->where('tugas_id', $tugas->id)->get()->keyBy('santri_id');
        $this->baris = [];

        foreach (app(LembarNilai::class)->santri($mk->kelas_id) as $s) {
            $k = $kumpul->get($s['id']);
            $this->baris[$s['id']] = [
                'kumpul' => $k?->dikumpulkan_pada !== null,
                'nilai' => $k?->nilai === null ? null : rtrim(rtrim(number_format((float) $k->nilai, 2, ',', ''), '0'), ','),
                'umpan_balik' => $k?->umpan_balik,
            ];
        }
    }

    public function simpan(): void
    {
        $tugas = $this->tugas();
        $lama = TugasKumpul::query()->where('tugas_id', $tugas->id)->get()->keyBy('santri_id');
        $entri = [];

        foreach ($this->baris as $santriId => $b) {
            $nilai = trim((string) ($b['nilai'] ?? ''));
            $k = $lama->get($santriId);

            if (! $b['kumpul'] && $nilai === '' && $k === null) {
                continue;
            }

            $entri[] = [
                'santri_id' => (int) $santriId,
                'dikumpulkan_pada' => $b['kumpul'] || $nilai !== '' ? ($k?->dikumpulkan_pada?->toDateTimeString() ?? now()->toDateTimeString()) : null,
                'nilai' => $nilai === '' ? null : str_replace(',', '.', $nilai),
                'umpan_balik' => ($b['umpan_balik'] ?? null) ?: null,
            ];
        }

        if ($entri === []) {
            Aksi::beritahuGagal('Belum ada pengumpulan atau nilai yang diisi.');

            return;
        }

        if (Aksi::jalankanAtauBeritahu(app(NilaiTugas::class), ['tugas_id' => $tugas->id, 'entri' => $entri], 'Nilai tugas tersimpan.') !== null) {
            $this->muat();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tugas = $this->tugas();
        $mk = MapelKelas::query()->with(['kelas', 'mapel'])->findOrFail($tugas->mapel_kelas_id);

        return [
            'tugas' => $tugas,
            'mk' => $mk,
            'santri' => collect(app(LembarNilai::class)->santri($mk->kelas_id))->keyBy('id'),
            'kumpul' => TugasKumpul::query()->where('tugas_id', $tugas->id)->get()->keyBy('santri_id'),
        ];
    }
}
