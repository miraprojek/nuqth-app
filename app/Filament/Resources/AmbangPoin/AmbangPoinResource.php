<?php

namespace App\Filament\Resources\AmbangPoin;

use App\Actions\Bk\SimpanAmbangPoin;
use App\Enums\TindakanDisiplin;
use App\Filament\Resources\AmbangPoin\Pages\ManageAmbangPoin;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\Pilihan;
use App\Models\AmbangPoin;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Ambang poin → tindakan disiplin otomatis (D-067). Ambang milik unit menggantikan ambang umum.
 * Ambang "surat panggilan"/"skorsing" menerbitkan Surat Panggilan Wali bernomor + PDF secara otomatis. R2.
 */
class AmbangPoinResource extends Resource
{
    protected static ?string $model = AmbangPoin::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Pembinaan;

    protected static ?string $navigationParentItem = 'BK & Disiplin';

    protected static ?string $navigationLabel = 'Ambang Poin';

    protected static ?string $modelLabel = 'ambang poin';

    protected static ?string $pluralModelLabel = 'Ambang Poin';

    protected static ?string $slug = 'ambang-poin';

    protected static ?int $navigationSort = 77;

    /** @return list<Field> */
    private static function isian(bool $baru): array
    {
        return array_values(array_filter([
            $baru ? Select::make('unit_id')->label('Berlaku untuk unit')->options(fn (): array => Pilihan::unit())->placeholder('Semua unit') : null,
            TextInput::make('poin_minimal')->label('Poin bersih minimal')->numeric()->minValue(1)->maxValue(1000)->required(),
            Select::make('tindakan')->label('Tindakan')->options(TindakanDisiplin::class)->required(),
            TextInput::make('label')->label('Label')->required()->maxLength(150),
            Toggle::make('is_aktif')->label('Aktif')->default(true),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->emptyStateHeading('Belum ada ambang poin')
            ->emptyStateDescription('Tanpa ambang, tindakan disiplin dan surat panggilan tidak dipicu otomatis.')
            ->defaultSort('poin_minimal')
            ->columns([
                TextColumn::make('poin_minimal')->label('Poin minimal')->alignEnd()->sortable(),
                TextColumn::make('tindakan')->label('Tindakan')->badge(),
                TextColumn::make('label')->label('Label')->wrap(),
                TextColumn::make('unit_id')->label('Berlaku')->formatStateUsing(fn (?int $state): string => $state === null ? 'Semua unit' : (Pilihan::unit()[$state] ?? '—'))->placeholder('Semua unit'),
                IconColumn::make('is_aktif')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah ambang')->icon(Heroicon::OutlinedPlus)
                    ->visible(fn (): bool => Aksi::bisa('bk.kategori'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(SimpanAmbangPoin::class), Aksi::polos($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (): bool => Aksi::bisa('bk.kategori'))
                    ->fillForm(fn (AmbangPoin $r): array => ['poin_minimal' => $r->poin_minimal, 'tindakan' => $r->tindakan->value, 'label' => $r->label, 'is_aktif' => $r->is_aktif])
                    ->schema(self::isian(false))
                    ->action(fn (AmbangPoin $r, array $data) => Aksi::modal(app(SimpanAmbangPoin::class), ['id' => $r->id, 'unit_id' => $r->unit_id, ...Aksi::polos($data), 'is_aktif' => (bool) ($data['is_aktif'] ?? false)])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAmbangPoin::route('/')];
    }
}
