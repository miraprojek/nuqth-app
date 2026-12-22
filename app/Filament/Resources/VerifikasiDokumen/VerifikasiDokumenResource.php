<?php

namespace App\Filament\Resources\VerifikasiDokumen;

use App\Actions\Verifikasi\CabutVerifikasiDokumen;
use App\Enums\JenisDokumenVerifikasi;
use App\Enums\StatusDokumenVerifikasi;
use App\Filament\Resources\VerifikasiDokumen\Pages\ListVerifikasiDokumen;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\DokumenVerifikasi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Daftar kode QR verifikasi dokumen akademik (Tahap 12D-1, D-164): lihat halaman publik, cabut beralasan (R2). */
class VerifikasiDokumenResource extends Resource
{
    protected static ?string $model = DokumenVerifikasi::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sistem;

    protected static ?string $navigationLabel = 'Verifikasi Dokumen';

    protected static ?string $modelLabel = 'kode verifikasi';

    protected static ?string $pluralModelLabel = 'Verifikasi Dokumen';

    protected static ?string $slug = 'verifikasi-dokumen';

    protected static ?int $navigationSort = 60;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('unit'))
            ->columns([
                TextColumn::make('kode')->label('Kode')->fontFamily('mono')->searchable()->copyable(),
                TextColumn::make('jenis_dokumen')->label('Jenis')->badge()->color('gray'),
                TextColumn::make('unit.kode')->label('Unit'),
                TextColumn::make('metadata_publik_json.pemilik')->label('Pemilik / cakupan')
                    ->state(fn (DokumenVerifikasi $r): ?string => $r->metadata_publik_json['pemilik'] ?? $r->metadata_publik_json['cakupan'] ?? null),
                TextColumn::make('periode_label')->label('Periode'),
                IconColumn::make('final')->label('Final')->boolean(),
                TextColumn::make('diterbitkan_at')->label('Terbit')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('jenis_dokumen')->label('Jenis')->options(JenisDokumenVerifikasi::class),
                SelectFilter::make('status')->label('Status')->options(StatusDokumenVerifikasi::class),
            ])
            ->recordActions([
                Action::make('buka')->label('Halaman verifikasi')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (DokumenVerifikasi $r): string => $r->url(), shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('cabut')->label('Cabut kode')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (DokumenVerifikasi $r): bool => $r->status !== StatusDokumenVerifikasi::Dicabut && (auth()->user()?->can('verifikasi_dokumen.cabut') ?? false))
                        ->modalDescription('Kode yang dicabut tampil "DICABUT" di halaman verifikasi publik (alasan tidak ditampilkan). Tindakan ini tercatat di audit dan tidak bisa dibatalkan; cetak ulang dokumen untuk kode baru.')
                        ->schema([Textarea::make('alasan')->label('Alasan pencabutan')->required()->minLength(10)->maxLength(255)])
                        ->action(fn (DokumenVerifikasi $r, array $data) => Aksi::jalankanAtauBeritahu(app(CabutVerifikasiDokumen::class), ['dokumen_verifikasi_id' => $r->id, 'alasan' => $data['alasan']])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListVerifikasiDokumen::route('/')];
    }
}
