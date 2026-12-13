<?php

namespace App\Filament\Resources\Kelas\RelationManagers;

use App\Actions\Akademik\TempatkanSantri;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusSantri;
use App\Filament\Support\Aksi;
use App\Models\Kelas;
use App\Models\Santri;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Anggota kelas (riwayat kelas_santri) + penempatan santri lewat Action TempatkanSantri. */
class AnggotaRelationManager extends RelationManager
{
    protected static string $relationship = 'anggota';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Anggota kelas';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        /** @var Kelas $kelas */
        $kelas = $this->getOwnerRecord();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('santri'))
            ->defaultSort('status')
            ->columns([
                TextColumn::make('santri.nis')->label('NIS')->searchable(),
                TextColumn::make('santri.nama')->label('Nama')->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('mulai')->label('Mulai')->date('d M Y'),
                TextColumn::make('selesai')->label('Selesai')->date('d M Y')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(StatusKelasSantri::class)->default(StatusKelasSantri::Aktif->value),
            ])
            ->headerActions([
                Action::make('tempatkan')
                    ->label('Tempatkan '.mb_strtolower(istilah('santri')))
                    ->icon('heroicon-o-user-plus')
                    ->visible(fn (): bool => auth()->user()?->can('kelas.anggota') ?? false)
                    ->schema([
                        Select::make('santri_ids')
                            ->label(istilah('santri'))
                            ->helperText('Hanya '.mb_strtolower(istilah('santri')).' aktif di unit ini yang belum berada di kelas ini.')
                            ->multiple()
                            ->searchable()
                            ->required()
                            ->getSearchResultsUsing(fn (string $search): array => Santri::query()
                                ->where('unit_id', $kelas->unit_id)
                                ->where('status', StatusSantri::Aktif->value)
                                ->where(fn ($q) => $q->whereNull('kelas_id')->orWhere('kelas_id', '!=', $kelas->id))
                                ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
                                ->orderBy('nama')->limit(50)->get()
                                ->mapWithKeys(fn (Santri $s): array => [$s->id => "{$s->nis} — {$s->nama}"])->all())
                            ->getOptionLabelsUsing(fn (array $values): array => Santri::query()->whereKey($values)->get()
                                ->mapWithKeys(fn (Santri $s): array => [$s->id => "{$s->nis} — {$s->nama}"])->all()),
                        DatePicker::make('tanggal')->label('Tanggal mulai')->default(now()),
                    ])
                    ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(TempatkanSantri::class), [
                        'kelas_id' => $kelas->id,
                        'santri_ids' => $data['santri_ids'],
                        'tanggal' => $data['tanggal'] ?? null,
                    ])),
            ]);
    }
}
