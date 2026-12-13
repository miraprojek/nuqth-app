<?php

namespace App\Filament\Resources\Santri\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Riwayat kelas santri (kelas_santri), hanya baca. */
class RiwayatKelasRelationManager extends RelationManager
{
    protected static string $relationship = 'riwayatKelas';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Riwayat kelas';
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['kelas' => fn ($k) => $k->withoutGlobalScope(SoftDeletingScope::class), 'tahunAjaran']))
            ->defaultSort('mulai', 'desc')
            ->columns([
                TextColumn::make('tahunAjaran.nama')->label('Tahun ajaran'),
                TextColumn::make('kelas.nama')->label('Kelas'),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('mulai')->label('Mulai')->date('d M Y'),
                TextColumn::make('selesai')->label('Selesai')->date('d M Y')->placeholder('—'),
                TextColumn::make('keterangan')->label('Keterangan')->placeholder('—'),
            ]);
    }
}
