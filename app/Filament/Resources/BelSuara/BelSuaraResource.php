<?php

namespace App\Filament\Resources\BelSuara;

use App\Actions\Sarpras\Bel\SimpanSuaraBel;
use App\Filament\Resources\BelSuara\Pages\ManageBelSuara;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\BelSuara;
use App\Support\FeatureFlags;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Pustaka suara bel: berkas audio (disk publik, diputar Layar Bel) atau teks TTS (dibacakan peramban, id-ID). */
class BelSuaraResource extends Resource
{
    protected static ?string $model = BelSuara::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMusicalNote;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Suara Bel';

    protected static ?string $modelLabel = 'suara bel';

    protected static ?string $pluralModelLabel = 'Suara Bel';

    protected static ?string $slug = 'sarpras/suara-bel';

    protected static ?int $navigationSort = 87;

    public static function canAccess(): bool
    {
        return app(FeatureFlags::class)->enabled('bel_digital') && parent::canAccess();
    }

    /** @return array<int, Component> */
    private static function isian(bool $baru): array
    {
        return [
            TextInput::make('nama')->label('Nama')->required()->maxLength(100),
            Radio::make('jenis')->label('Jenis')->options(['audio' => 'Berkas audio', 'tts' => 'Teks dibacakan (TTS)'])->default('audio')->inline()->live()->required(),
            FileUpload::make('berkas')->label('Berkas audio (mp3/ogg/wav, maks. 5 MB)')->disk('public')->directory('bel/suara')->visibility('public')
                ->acceptedFileTypes(['audio/mpeg', 'audio/ogg', 'audio/wav', 'audio/x-wav'])->maxSize(5120)
                ->visible(fn (Get $get): bool => $get('jenis') === 'audio')->required(fn (Get $get): bool => $baru && $get('jenis') === 'audio'),
            Textarea::make('teks_tts')->label('Teks yang dibacakan')->rows(2)->maxLength(500)
                ->visible(fn (Get $get): bool => $get('jenis') === 'tts')->required(fn (Get $get): bool => $get('jenis') === 'tts'),
            TextInput::make('durasi_detik')->label('Durasi (detik)')->numeric()->minValue(1)->maxValue(600),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function input(array $data): array
    {
        return [...Aksi::polos($data), 'durasi_detik' => filled($data['durasi_detik'] ?? null) ? (int) $data['durasi_detik'] : null];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->emptyStateIcon(Heroicon::OutlinedMusicalNote)
            ->emptyStateHeading('Belum ada suara bel')
            ->emptyStateDescription('Tanpa suara khusus, Layar Bel memakai nada bawaan.')
            ->columns([
                TextColumn::make('nama')->label('Nama')->searchable(),
                TextColumn::make('jenis')->label('Jenis')->badge()->color('gray')->formatStateUsing(fn (string $state): string => $state === 'tts' ? 'TTS' : 'Audio'),
                TextColumn::make('teks_tts')->label('Teks')->limit(60)->placeholder('—'),
                TextColumn::make('durasi_detik')->label('Durasi')->suffix(' dtk')->placeholder('—')->extraAttributes(['class' => 'nq-angka'])->alignEnd(),
            ])
            ->headerActions([
                Action::make('tambah')->label('Tambah suara')->icon(Heroicon::OutlinedPlus)->visible(fn (): bool => Aksi::bisa('bel.kelola'))
                    ->schema(self::isian(true))
                    ->action(fn (array $data) => Aksi::modal(app(SimpanSuaraBel::class), self::input($data))),
            ])
            ->recordActions([
                Action::make('ubah')->label('Ubah')->icon(Heroicon::OutlinedPencilSquare)->visible(fn (): bool => Aksi::bisa('bel.kelola'))
                    ->fillForm(fn (BelSuara $r): array => $r->only(['nama', 'jenis', 'berkas', 'teks_tts', 'durasi_detik']))
                    ->schema(self::isian(false))
                    ->action(fn (array $data, BelSuara $r) => Aksi::modal(app(SimpanSuaraBel::class), [...self::input($data), 'bel_suara_id' => $r->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBelSuara::route('/')];
    }
}
