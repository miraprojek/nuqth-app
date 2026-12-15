<?php

namespace App\Filament\Resources\AlumniInfo;

use App\Actions\Komunikasi\Alumni\SimpanInfoAlumni;
use App\Filament\Resources\AlumniInfo\Pages\ManageAlumniInfo;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\AlumniInfo;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Info lowongan, beasiswa, dan kegiatan untuk alumni. */
class AlumniInfoResource extends Resource
{
    public const JENIS = ['lowongan' => 'Lowongan kerja', 'beasiswa' => 'Beasiswa', 'kegiatan' => 'Kegiatan'];

    protected static ?string $model = AlumniInfo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Info Alumni';

    protected static ?string $modelLabel = 'info alumni';

    protected static ?string $pluralModelLabel = 'Info Alumni';

    protected static ?string $slug = 'layanan/info-alumni';

    protected static ?int $navigationSort = 89;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('alumni') && parent::canAccess();
    }

    public static function canViewAny(): bool
    {
        return Aksi::bisa('alumni.view');
    }

    /** @return array<int, Component> */
    private static function isian(): array
    {
        return [
            Select::make('jenis')->label('Jenis')->options(self::JENIS)->required(),
            TextInput::make('judul')->label('Judul')->required()->maxLength(191),
            Textarea::make('isi')->label('Isi')->required()->rows(5)->maxLength(5000),
            TextInput::make('tautan')->label('Tautan')->url()->maxLength(255),
            DatePicker::make('batas_waktu')->label('Batas waktu')->native(false)->displayFormat('d/m/Y'),
            Toggle::make('terbit')->label('Terbitkan')->default(true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        $d = [...Aksi::polos($data), 'terbit' => (bool) ($data['terbit'] ?? false)];
        if (isset($d['batas_waktu'])) {
            $d['batas_waktu'] = substr((string) $d['batas_waktu'], 0, 10);
        }

        return $d;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->when(! Aksi::bisa('alumni.kelola'), fn (Builder $w) => $w->where('terbit', true)))
            ->emptyStateIcon(Heroicon::OutlinedNewspaper)
            ->emptyStateHeading('Belum ada info alumni')
            ->columns([
                TextColumn::make('judul')->label('Judul')->searchable()->wrap()->url(fn (AlumniInfo $r): ?string => $r->tautan, shouldOpenInNewTab: true),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray')->formatStateUsing(fn (string $state): string => self::JENIS[$state] ?? $state),
                TextColumn::make('batas_waktu')->label('Batas')->date('d/m/Y')->placeholder('—')
                    ->description(fn (AlumniInfo $r): ?string => $r->batas_waktu?->isPast() ? 'Lewat' : null),
                IconColumn::make('terbit')->label('Terbit')->boolean(),
            ])
            ->filters([SelectFilter::make('jenis')->label('Jenis')->options(self::JENIS)])
            ->headerActions([
                Action::make('tambah')->label('Tambah info')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('alumni.kelola'))
                    ->schema(self::isian())
                    ->action(fn (array $data) => Aksi::modal(app(SimpanInfoAlumni::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('alumni.kelola'))
                    ->fillForm(fn (AlumniInfo $r): array => [...$r->only(['jenis', 'judul', 'isi', 'tautan', 'terbit']), 'batas_waktu' => $r->batas_waktu?->toDateString()])
                    ->schema(self::isian())
                    ->action(fn (array $data, AlumniInfo $r) => Aksi::modal(app(SimpanInfoAlumni::class), [...self::input($data), 'alumni_info_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAlumniInfo::route('/')];
    }
}
