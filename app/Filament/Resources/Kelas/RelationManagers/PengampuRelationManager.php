<?php

namespace App\Filament\Resources\Kelas\RelationManagers;

use App\Actions\Akademik\AturPengampu;
use App\Actions\Akademik\LepasMapelKelas;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Mapel yang diajarkan di kelas + pengampu (ustadz) + jam per minggu. */
class PengampuRelationManager extends RelationManager
{
    protected static string $relationship = 'mapelKelas';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Mapel & pengampu';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        /** @var Kelas $kelas */
        $kelas = $this->getOwnerRecord();
        $boleh = fn (): bool => auth()->user()?->can('kelas.update') ?? false;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mapel', 'pengampu.user'])->withCount('jadwal'))
            ->columns([
                TextColumn::make('mapel.nama')->label('Mapel'),
                TextColumn::make('mapel.kelompok')->label('Kelompok')->badge(),
                TextColumn::make('pengampu.user.name')->label('Pengampu')->placeholder('Belum ditentukan'),
                TextColumn::make('jam_per_minggu')->label('Jam/minggu'),
                TextColumn::make('jadwal_count')->label('Terjadwal'),
            ])
            ->headerActions([
                Action::make('atur')
                    ->label('Tambah mapel')
                    ->icon('heroicon-o-plus')
                    ->visible($boleh)
                    ->schema($this->formulir($kelas))
                    ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(AturPengampu::class), ['kelas_id' => $kelas->id, ...$data])),
            ])
            ->recordActions([
                Action::make('ubah')
                    ->label('Ubah')
                    ->icon('heroicon-o-pencil-square')
                    ->visible($boleh)
                    ->fillForm(fn (MapelKelas $record): array => [
                        'mapel_id' => $record->mapel_id,
                        'pegawai_id' => $record->pegawai_id,
                        'jam_per_minggu' => $record->jam_per_minggu,
                    ])
                    ->schema($this->formulir($kelas, true))
                    ->action(fn (MapelKelas $record, array $data) => Aksi::jalankanAtauBeritahu(app(AturPengampu::class), [
                        'kelas_id' => $kelas->id,
                        'mapel_id' => $record->mapel_id,
                        'pegawai_id' => $data['pegawai_id'] ?? null,
                        'jam_per_minggu' => $data['jam_per_minggu'],
                    ])),
                Action::make('lepas')
                    ->label('Lepas')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Mapel yang sudah dijadwalkan harus dihapus dari jadwal terlebih dahulu.')
                    ->visible($boleh)
                    ->action(fn (MapelKelas $record) => Aksi::jalankanAtauBeritahu(app(LepasMapelKelas::class), ['mapel_kelas_id' => $record->id])),
            ]);
    }

    /** @return list<Field> */
    private function formulir(Kelas $kelas, bool $ubah = false): array
    {
        return [
            Select::make('mapel_id')
                ->label('Mapel')
                ->helperText('Hanya mapel jalur '.$kelas->tipe_rombel->getLabel().' yang boleh diajarkan di rombel ini.')
                ->options(fn (): array => Mapel::query()->where('unit_id', $kelas->unit_id)->whereIn('rumpun', $kelas->tipe_rombel->rumpun())
                    ->where(fn (Builder $q) => $q->whereNull('bobot_sks')->orWhere('bobot_sks', '>', 0))->orderBy('urutan')->orderBy('nama')->pluck('nama', 'id')->all())
                ->searchable()
                ->required()
                ->disabled($ubah),
            Select::make('pegawai_id')->label('Pengampu')->options(fn (): array => Pilihan::pegawai())->searchable(),
            TextInput::make('jam_per_minggu')->label('Jam per minggu')->numeric()->minValue(0)->maxValue(40)->default(2)->required(),
        ];
    }
}
