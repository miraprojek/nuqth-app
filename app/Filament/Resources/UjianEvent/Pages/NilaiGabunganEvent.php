<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\SinkronNilaiGabungan;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\KomponenNilai;
use App\Queries\Ujian\GabunganNilai;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Pratinjau & kirim nilai gabungan Tulis + Lisan + CBT ke lembar nilai rombel (Tahap 12C-2, D-161). R2.
 */
class NilaiGabunganEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.nilai-gabungan';

    protected static ?string $navigationLabel = 'Nilai gabungan';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static function modaHalaman(): array
    {
        return ModaUjian::cases();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sinkron')->label('Kirim ke lembar nilai')->icon(Heroicon::OutlinedArrowUpOnSquare)
                ->visible(fn (): bool => Aksi::bisa('nilai.sinkron_ujian'))
                ->modalDescription('Hanya peserta dengan nilai lengkap yang dikirim. Lembar atau rapor yang sudah final dilewati.')
                ->fillForm(function (): array {
                    $a = GabunganNilai::atur($this->event());

                    return ['bobot' => ['tulis' => $a['tulis'], 'lisan' => $a['lisan'], 'cbt' => $a['cbt']], 'komponen_nilai_id' => GabunganNilai::komponenTujuan($this->event())];
                })
                ->schema(fn (): array => [
                    TextInput::make('bobot.tulis')->label('Bobot tulis')->integer()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('bobot.lisan')->label('Bobot lisan')->integer()->minValue(0)->maxValue(100)->required(),
                    TextInput::make('bobot.cbt')->label('Bobot CBT')->integer()->minValue(0)->maxValue(100)->required(),
                    Select::make('komponen_nilai_id')->label('Komponen nilai tujuan')->required()
                        ->helperText('Rombel pondok: PAS = kolom ASAS KHS, PTS = kolom ASTS (atur di Pengaturan Rapor).')
                        ->options(KomponenNilai::query()->where('unit_id', $this->event()->unit_id)->where('is_aktif', true)->orderBy('urutan')->pluck('nama', 'id')),
                    CheckboxList::make('mapel_kelas_id')->label('Mapel (kosong = semua)')->columns(2)
                        ->options(collect(GabunganNilai::hitung($this->event()))->mapWithKeys(fn (array $m): array => [$m['mapel_kelas_id'] => "{$m['mapel']} · {$m['kelas']}"])),
                ])
                ->action(fn (array $data) => $this->kerjakan(app(SinkronNilaiGabungan::class), [
                    'bobot' => $data['bobot'], 'komponen_nilai_id' => (int) $data['komponen_nilai_id'], 'mapel_kelas_id' => array_map('intval', $data['mapel_kelas_id'] ?? []),
                ])),
        ];
    }

    protected function getViewData(): array
    {
        return ['mapel' => GabunganNilai::hitung($this->event()), 'bobot' => GabunganNilai::atur($this->event())];
    }
}
