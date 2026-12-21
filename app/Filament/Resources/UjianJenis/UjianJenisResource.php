<?php

namespace App\Filament\Resources\UjianJenis;

use App\Actions\Ujian\SimpanJenisUjian;
use App\Enums\JenisUjian;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianJenis\Pages\ManageUjianJenis;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\UjianJenis;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Jenis event ujian yang dapat diatur pondok; dibuka dari halaman Event Ujian (Tahap 12C-1). */
class UjianJenisResource extends Resource
{
    protected static ?string $model = UjianJenis::class;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'jenis ujian';

    protected static ?string $pluralModelLabel = 'Jenis Ujian';

    protected static ?string $slug = 'jenis-ujian';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('kode')->label('Kode')->required()->maxLength(20)->helperText('Huruf, angka, atau tanda hubung. Dipakai di nomor peserta.'),
            TextInput::make('nama')->label('Nama')->required()->maxLength(100),
            Select::make('moda')->label('Moda bawaan')->options(ModaUjian::class)->required(),
            Select::make('setara')->label('Setara penilaian')->options(JenisUjian::class)->required()->helperText('Menentukan komponen nilai bawaan.'),
            Toggle::make('perlu_kartu')->label('Perlu kartu peserta')->default(true),
            Toggle::make('perlu_ruang')->label('Perlu pembagian ruang')->default(true),
            Toggle::make('perlu_naskah')->label('Perlu naskah soal'),
            Toggle::make('perlu_berita_acara')->label('Perlu berita acara'),
            TextInput::make('urutan')->label('Urutan tampil')->numeric()->minValue(0)->maxValue(999)->default(0),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('urutan')
            ->paginated(false)
            ->columns([
                TextColumn::make('kode')->label('Kode')->weight('semibold')->extraAttributes(['class' => 'nq-kode']),
                TextColumn::make('nama')->label('Nama')->wrap(),
                TextColumn::make('moda')->label('Moda')->badge()->color('gray'),
                IconColumn::make('perlu_kartu')->label('Kartu')->boolean(),
                IconColumn::make('perlu_ruang')->label('Ruang')->boolean(),
                IconColumn::make('perlu_naskah')->label('Naskah')->boolean(),
                IconColumn::make('perlu_berita_acara')->label('Berita acara')->boolean(),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->successNotification(null)
                    ->using(fn (UjianJenis $record, array $data) => Aksi::modal(app(SimpanJenisUjian::class), [...Aksi::polos($data), 'ujian_jenis_id' => $record->id])->subject),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUjianJenis::route('/')];
    }
}
