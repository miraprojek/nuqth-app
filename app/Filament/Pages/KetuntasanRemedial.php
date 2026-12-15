<?php

namespace App\Filament\Pages;

use App\Actions\Akademik\Nilai\CatatRemedial;
use App\Enums\Semester;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\MapelKelas;
use App\Queries\Akademik\LembarNilai;
use App\Support\Akademik\AksesNilai;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Ketuntasan KKM/KKTP & remedial per kelas-mapel (SPEC §6.3). Nilai rapor setelah remedial
 * = maks(nilai awal, min(remedial, KKM)) — dihitung di Action CatatRemedial (D-056).
 */
class KetuntasanRemedial extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Ketuntasan & Remedial';

    protected static ?string $title = 'Ketuntasan & Remedial';

    protected static ?string $slug = 'ketuntasan-remedial';

    protected static ?int $navigationSort = 21;

    protected string $view = 'filament.pages.akademik.ketuntasan-remedial';

    #[Url(as: 'mk')]
    public ?int $mapelKelasId = null;

    #[Url(as: 'smt')]
    public ?int $semester = null;

    public bool $hanyaBelum = true;

    /** @var array<int, string|null> santri_id => nilai remedial (isian) */
    public array $isian = [];

    public ?string $tanggal = null;

    public static function canAccess(): bool
    {
        return InputNilai::canAccess();
    }

    public function mount(): void
    {
        $this->tanggal = now()->toDateString();
        $this->semester ??= $this->mk()?->kelas?->tahunAjaran?->semester_aktif->value ?? Semester::Ganjil->value;
    }

    public function catat(int $santriId): void
    {
        $nilai = trim((string) ($this->isian[$santriId] ?? ''));

        try {
            $hasil = Aksi::jalankan(app(CatatRemedial::class), [
                'mapel_kelas_id' => $this->mapelKelasId,
                'semester' => $this->semester,
                'santri_id' => $santriId,
                'nilai_remedial' => str_replace(',', '.', $nilai),
                'tanggal' => $this->tanggal,
            ]);
        } catch (ValidationException $e) {
            Aksi::beritahuGagal((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException $e) {
            Aksi::beritahuGagal($e->getMessage());

            return;
        }

        if ($hasil->isOk()) {
            unset($this->isian[$santriId]);
            Notification::make()->title((string) $hasil->message)->success()->send();
        }
    }

    private function mk(): ?MapelKelas
    {
        if ($this->mapelKelasId === null) {
            return null;
        }

        $mk = MapelKelas::query()->with(['kelas.tahunAjaran', 'mapel'])->find($this->mapelKelasId);

        return $mk !== null && AksesNilai::bolehMapelKelas(Aksi::actor(), $mk) ? $mk : null;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $mk = $this->mk();
        $lembar = $mk === null ? null : app(LembarNilai::class)->untuk($mk, Semester::tryFrom((int) $this->semester) ?? Semester::Ganjil);
        $baris = collect($lembar['baris'] ?? []);
        $dinilai = $baris->filter(fn (array $b): bool => $b['rapor'] !== null);

        return [
            'pilihan' => InputNilai::pilihan(),
            'lembar' => $lembar,
            'baris' => $this->hanyaBelum ? $baris->filter(fn (array $b): bool => $b['tuntas'] === false || $b['remedial'] !== null)->values() : $baris,
            'ringkas' => [
                'dinilai' => $dinilai->count(),
                'tuntas' => $dinilai->where('tuntas', true)->count(),
                'belum' => $dinilai->where('tuntas', false)->count(),
                'remedial' => $baris->whereNotNull('remedial')->count(),
            ],
            'bolehCatat' => auth()->user()?->can('nilai.remedial') ?? false,
            'semesterPilihan' => collect(Semester::cases())->mapWithKeys(fn (Semester $s): array => [$s->value => $s->getLabel()])->all(),
        ];
    }
}
