<?php

namespace App\Filament\Resources\Santri\RelationManagers;

use App\Actions\Santri\BuatWali;
use App\Actions\Santri\HubungkanWali;
use App\Actions\Santri\LepasWali;
use App\Enums\HubunganWali;
use App\Filament\Support\Aksi;
use App\Models\Santri;
use App\Models\Wali;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Wali santri (pivot santri_wali): hubungkan wali yang ada, tambah wali baru, lepas. */
class WaliRelationManager extends RelationManager
{
    protected static string $relationship = 'wali';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return istilah('wali');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        /** @var Santri $santri */
        $santri = $this->getOwnerRecord();
        $boleh = fn (): bool => auth()->user()?->can('wali.update') ?? false;

        return $table
            ->recordTitleAttribute('nama')
            ->columns([
                TextColumn::make('nama')->label('Nama'),
                TextColumn::make('pivot.hubungan')->label('Hubungan')
                    ->formatStateUsing(fn (?string $state): string => HubunganWali::tryFrom((string) $state)?->getLabel() ?? '—'),
                TextColumn::make('phone')->label('HP')->placeholder('—'),
                TextColumn::make('pekerjaan')->label('Pekerjaan')->placeholder('—'),
                IconColumn::make('pivot.is_utama')->label('Utama')->boolean(),
                IconColumn::make('pivot.boleh_terima_notif')->label('Notifikasi')->boolean(),
            ])
            ->headerActions([
                Action::make('hubungkan')
                    ->label('Hubungkan wali yang ada')
                    ->icon('heroicon-o-link')
                    ->color('gray')
                    ->visible($boleh)
                    ->schema([
                        Select::make('wali_id')
                            ->label(istilah('wali'))
                            ->helperText('Cari nama atau nomor HP (mis. wali kakak/adik).')
                            ->searchable()
                            ->required()
                            ->getSearchResultsUsing(fn (string $search): array => Wali::query()
                                ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                                ->limit(30)->get()
                                ->mapWithKeys(fn (Wali $w): array => [$w->id => $w->nama.($w->phone ? " ({$w->phone})" : '')])->all())
                            ->getOptionLabelUsing(fn (mixed $value): ?string => Wali::query()->find($value)?->nama),
                        Select::make('hubungan')->label('Hubungan')->options(HubunganWali::class)->required(),
                        Toggle::make('is_utama')->label('Wali utama'),
                        Toggle::make('boleh_terima_notif')->label('Terima notifikasi')->default(true),
                    ])
                    ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(HubungkanWali::class), ['santri_id' => $santri->id, ...$data])),
                Action::make('tambah')
                    ->label('Tambah wali baru')
                    ->icon('heroicon-o-plus')
                    ->visible(fn (): bool => auth()->user()?->can('wali.create') ?? false)
                    ->schema([
                        TextInput::make('nama')->label('Nama')->required()->maxLength(150),
                        Select::make('hubungan')->label('Hubungan')->options(HubunganWali::class)->required(),
                        TextInput::make('phone')->label('No. HP')->tel()->maxLength(20),
                        TextInput::make('email')->label('Email')->email()->maxLength(150),
                        TextInput::make('pekerjaan')->label('Pekerjaan')->maxLength(100),
                        Select::make('penghasilan_range')->label('Penghasilan per bulan')->options(Wali::PILIHAN_PENGHASILAN),
                        Textarea::make('alamat')->label('Alamat')->rows(2)->maxLength(500),
                        Toggle::make('is_utama')->label('Wali utama'),
                    ])
                    ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(BuatWali::class), ['santri_id' => $santri->id, ...$data])),
            ])
            ->recordActions([
                Action::make('lepas')
                    ->label('Lepas')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Hubungan wali dengan santri ini dihapus; data wali tetap tersimpan.')
                    ->visible($boleh)
                    ->action(fn (Wali $record) => Aksi::jalankanAtauBeritahu(app(LepasWali::class), ['santri_id' => $santri->id, 'wali_id' => $record->id])),
            ]);
    }
}
