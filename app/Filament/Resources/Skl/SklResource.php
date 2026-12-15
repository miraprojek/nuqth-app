<?php

namespace App\Filament\Resources\Skl;

use App\Actions\Akademik\Skl\CabutSkl;
use App\Enums\StatusSkl;
use App\Filament\Resources\Skl\Pages\ListSkl;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Skl;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** SKL / E-Ijazah ber-QR (SPEC §6.3): terbit dari rapor final, verifikasi publik, cabut beralasan. */
class SklResource extends Resource
{
    protected static ?string $model = Skl::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Akademik;

    protected static ?string $navigationLabel = 'SKL & E-Ijazah';

    protected static ?string $modelLabel = 'SKL';

    protected static ?string $pluralModelLabel = 'SKL & E-Ijazah';

    protected static ?string $slug = 'skl';

    protected static ?int $navigationSort = 26;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['santri' => fn ($s) => $s->withoutGlobalScopes()->withTrashed(), 'unit']))
            ->columns([
                TextColumn::make('nomor')->label('Nomor')->fontFamily('mono')->searchable(),
                TextColumn::make('santri.nama')->label(fn (): string => istilah('santri'))->searchable(),
                TextColumn::make('unit.kode')->label('Unit'),
                TextColumn::make('tanggal_lulus')->label('Tanggal lulus')->date('d/m/Y')->sortable(),
                TextColumn::make('rata_rata')->label('Rata-rata')->numeric(2)->alignEnd(),
                TextColumn::make('kode_verifikasi')->label('Kode QR')->fontFamily('mono')->copyable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusSkl::class),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->url(fn (Skl $r): string => route('filament.admin.akademik.skl', ['skl' => $r->id]), shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('verifikasi')->label('Halaman verifikasi')->icon(Heroicon::OutlinedQrCode)
                        ->url(fn (Skl $r): string => $r->urlVerifikasi(), shouldOpenInNewTab: true),
                    Action::make('cabut')->label('Cabut SKL')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (Skl $r): bool => $r->status === StatusSkl::Terbit && (auth()->user()?->can('skl.cabut') ?? false))
                        ->modalDescription('SKL yang dicabut tampil "Dokumen dicabut" di halaman verifikasi QR. Tindakan ini tercatat di audit dan tidak bisa dibatalkan; terbitkan SKL baru bila perlu.')
                        ->schema([Textarea::make('alasan')->label('Alasan pencabutan')->required()->minLength(10)->maxLength(255)])
                        ->action(fn (Skl $r, array $data) => Aksi::jalankanAtauBeritahu(app(CabutSkl::class), ['skl_id' => $r->id, 'alasan' => $data['alasan']])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSkl::route('/')];
    }
}
