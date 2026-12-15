<?php

namespace App\Filament\Resources\Ujian\Pages;

use App\Actions\Akademik\Ujian\AturPesertaCbt;
use App\Actions\Akademik\Ujian\KoreksiJawaban;
use App\Actions\Akademik\Ujian\PerbaruiTokenUjian;
use App\Enums\JenisSoal;
use App\Enums\StatusUjian;
use App\Filament\Resources\Ujian\UjianResource;
use App\Filament\Support\Aksi;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Support\Akademik\AnalisisButir;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Pengawasan CBT (SPEC §6.3): token, status peserta hampir real-time (poll 5 dtk), pindah tab,
 * jeda/lanjut/reset login/tambah waktu, koreksi jawaban uraian, dan ringkasan analisis butir.
 */
class AwasiUjian extends Page
{
    use InteractsWithRecord;

    protected static string $resource = UjianResource::class;

    protected string $view = 'filament.pages.akademik.awasi-ujian';

    /** @var array<int, array{skor?: string|null, umpan_balik?: string|null}> */
    public array $koreksi = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(auth()->user()?->can('ujian.view') ?? false, 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Pengawasan: '.$this->ujian()->judul;
    }

    private function ujian(): Ujian
    {
        /** @var Ujian $u */
        $u = $this->getRecord();

        return $u;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('token')->label('Token baru')->icon(Heroicon::OutlinedKey)->color('gray')
                ->visible(fn (): bool => $this->ujian()->status === StatusUjian::Terbit && (auth()->user()?->can('ujian.awasi') ?? false))
                ->requiresConfirmation()
                ->modalDescription('Token lama tidak berlaku lagi untuk login baru. Peserta yang sedang mengerjakan tidak terpengaruh.')
                ->action(function (): void {
                    Aksi::jalankanAtauBeritahu(app(PerbaruiTokenUjian::class), ['ujian_id' => $this->ujian()->id]);
                    $this->getRecord()->refresh();
                }),
            Action::make('kartu')->label('Kartu peserta')->icon(Heroicon::OutlinedIdentification)->color('gray')
                ->url(fn (): string => route('filament.admin.akademik.kartu-ujian', ['ujian' => $this->ujian()->id]), shouldOpenInNewTab: true),
        ];
    }

    public function aturPeserta(int $pesertaId, string $aksi, ?int $menit = null): void
    {
        Aksi::jalankanAtauBeritahu(app(AturPesertaCbt::class), array_filter([
            'peserta_id' => $pesertaId, 'aksi' => $aksi, 'menit' => $menit,
        ], fn (mixed $v): bool => $v !== null));
    }

    public function simpanKoreksi(int $jawabanId): void
    {
        $isi = $this->koreksi[$jawabanId] ?? [];
        $hasil = Aksi::jalankanAtauBeritahu(app(KoreksiJawaban::class), [
            'jawaban_id' => $jawabanId,
            'skor' => str_replace(',', '.', trim((string) ($isi['skor'] ?? ''))),
            'umpan_balik' => ($isi['umpan_balik'] ?? null) ?: null,
        ], 'Koreksi tersimpan.');

        if ($hasil !== null) {
            unset($this->koreksi[$jawabanId]);
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ujian = $this->ujian()->loadMissing('mapel');
        $peserta = UjianPeserta::query()->where('ujian_id', $ujian->id)
            ->with(['santri' => fn ($q) => $q->withoutGlobalScopes(), 'kelas' => fn ($q) => $q->withoutGlobalScopes()])
            ->get()->sortBy(fn (UjianPeserta $p): string => $p->kelas->nama.'|'.$p->santri->nama)->values();

        $bobot = $ujian->butir()->pluck('bobot', 'soal_id')->all();
        $esai = Jawaban::query()
            ->whereIn('ujian_peserta_id', $peserta->pluck('id'))
            ->whereHas('soal', fn ($q) => $q->withoutGlobalScopes()->withTrashed()->where('jenis', JenisSoal::Esai->value))
            ->whereNull('dikoreksi_pada')
            ->with(['soal' => fn ($q) => $q->withoutGlobalScopes()->withTrashed()])
            ->limit(50)->get();

        $analisis = is_array($ujian->analisis) ? $ujian->analisis : null;
        $soalAnalisis = $analisis === null ? collect() : Soal::query()->withoutGlobalScopes()->withTrashed()->with('opsi')->whereIn('id', array_keys($analisis['butir'] ?? []))->get()->keyBy('id');

        return [
            'ujian' => $ujian,
            'peserta' => $peserta,
            'ringkas' => $peserta->countBy(fn (UjianPeserta $p): string => $p->status->value)->all(),
            'esai' => $esai,
            'bobot' => $bobot,
            'namaPeserta' => $peserta->mapWithKeys(fn (UjianPeserta $p): array => [$p->id => $p->santri->nama])->all(),
            'analisis' => $analisis,
            'soalAnalisis' => $soalAnalisis,
            'labelKesukaran' => ['mudah' => 'Mudah', 'sedang' => 'Sedang', 'sukar' => 'Sukar', 'belum' => '—'],
            'labelDayaBeda' => ['sangat_baik' => 'Sangat baik', 'baik' => 'Baik', 'cukup' => 'Cukup', 'buruk' => 'Perlu revisi', 'belum' => '—'],
            'bolehAwasi' => auth()->user()?->can('ujian.awasi') ?? false,
            'bolehKoreksi' => auth()->user()?->can('ujian.koreksi') ?? false,
            'aktif' => $ujian->status === StatusUjian::Terbit,
            'analisisKelas' => AnalisisButir::class,
        ];
    }
}
