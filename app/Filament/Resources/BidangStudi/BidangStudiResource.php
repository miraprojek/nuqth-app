<?php

namespace App\Filament\Resources\BidangStudi;

use App\Actions\Kurikulum\SimpanBidangStudi;
use App\Enums\TipeRombel;
use App\Filament\Resources\BidangStudi\Pages\ManageBidangStudi;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BidangStudi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Bidang studi TMI & kelompok mapel Kurikulum Merdeka beserta total SKS (Tahap 12B, D-140). */
class BidangStudiResource extends Resource
{
    protected static ?string $model = BidangStudi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'Bidang Studi & SKS';

    protected static ?string $modelLabel = 'bidang studi';

    protected static ?string $pluralModelLabel = 'Bidang Studi & SKS';

    protected static ?string $slug = 'kurikulum/bidang-studi';

    protected static ?int $navigationSort = 46;

    public static function canViewAny(): bool
    {
        return Aksi::bisa('silabus.kelola');
    }

    /** @return list<Component> */
    private static function isian(): array
    {
        return [
            TextInput::make('kode')->label('Kode')->required()->maxLength(20),
            TextInput::make('nama')->label('Nama')->required()->maxLength(120),
            TextInput::make('nama_arab')->label('Nama Arab')->maxLength(120)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
            Select::make('jalur')->label('Jalur')->options(TipeRombel::class)->required(),
            TextInput::make('fase')->label('Fase')->maxLength(20)->placeholder('mis. D, E–F'),
            TextInput::make('sks_biasa')->label('SKS TMI Biasa')->numeric()->minValue(0)->maxValue(400),
            TextInput::make('sks_intensif')->label('SKS TMI Intensif')->numeric()->minValue(0)->maxValue(400),
            TextInput::make('urutan')->label('Urutan')->numeric()->minValue(0)->maxValue(999)->default(0),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('mapel'))
            ->defaultSort('urutan')
            ->columns([
                TextColumn::make('nama')->label('Bidang studi')->searchable()->weight('semibold')->description(fn (BidangStudi $r): ?string => $r->fase === null ? null : "Fase {$r->fase}"),
                TextColumn::make('jalur')->label('Jalur')->badge()->color('gray'),
                TextColumn::make('mapel_count')->label('Mapel')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('sks_biasa')->label('SKS Biasa')->placeholder('—')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
                TextColumn::make('sks_intensif')->label('SKS Intensif')->placeholder('—')->alignEnd()->extraAttributes(['class' => 'nq-angka']),
            ])
            ->filters([SelectFilter::make('jalur')->label('Jalur')->options(TipeRombel::class)])
            ->headerActions([
                Action::make('tambah')->label('Tambah bidang studi')->icon(Heroicon::OutlinedPlus)->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanBidangStudi::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->schema(self::isian())
                    ->fillForm(fn (BidangStudi $record): array => $record->attributesToArray())
                    ->action(fn (array $data, BidangStudi $record) => Aksi::modal(app(SimpanBidangStudi::class), [...Aksi::polos($data), 'bidang_studi_id' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBidangStudi::route('/')];
    }
}
