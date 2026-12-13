<?php

namespace App\Filament\Resources\Santri\RelationManagers;

use App\Models\MutasiSantri;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Riwayat mutasi santri + cetak surat mutasi. */
class MutasiRelationManager extends RelationManager
{
    protected static string $relationship = 'mutasi';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Mutasi';
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['unitAsal', 'unitTujuan']))
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('tanggal')->label('Tanggal')->date('d M Y'),
                TextColumn::make('jenis')->label('Jenis')->badge(),
                TextColumn::make('nomor_surat')->label('Nomor surat'),
                TextColumn::make('unitAsal.kode')->label('Dari')->placeholder('—'),
                TextColumn::make('unitTujuan.kode')->label('Ke')->placeholder('—'),
                TextColumn::make('alasan')->label('Alasan')->limit(40),
            ])
            ->recordActions([
                Action::make('surat')
                    ->label('Cetak surat')
                    ->icon('heroicon-o-printer')
                    ->visible(fn (): bool => auth()->user()?->can('mutasi.view') ?? false)
                    ->url(fn (MutasiSantri $record): string => route('filament.admin.cetak.surat-mutasi', ['mutasi' => $record->id]), shouldOpenInNewTab: true),
            ]);
    }
}
