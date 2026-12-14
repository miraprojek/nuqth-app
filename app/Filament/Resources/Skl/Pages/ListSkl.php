<?php

namespace App\Filament\Resources\Skl\Pages;

use App\Actions\Akademik\Skl\TerbitkanSkl;
use App\Filament\Resources\Skl\SklResource;
use App\Filament\Support\Aksi;
use App\Models\Santri;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSkl extends ListRecords
{
    protected static string $resource = SklResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('terbitkan')
                ->label('Terbitkan SKL')
                ->icon(Heroicon::OutlinedAcademicCap)
                ->visible(fn (): bool => auth()->user()?->can('skl.terbitkan') ?? false)
                ->modalDescription('Nilai SKL = rata-rata nilai rapor final/terbit per mapel. Nomor & kode QR dibuat otomatis.')
                ->schema([
                    Select::make('santri_id')->label(istilah('santri'))->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Santri::query()
                            ->where(fn ($q) => $q->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
                            ->orderBy('nama')->limit(30)->get()->mapWithKeys(fn (Santri $s): array => [$s->id => $s->nama.' — '.$s->nis])->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Santri::query()->find($value)?->nama),
                    DatePicker::make('tanggal_lulus')->label('Tanggal lulus')->required()->default(now()),
                ])
                ->action(fn (array $data) => Aksi::jalankanAtauBeritahu(app(TerbitkanSkl::class), [
                    'santri_id' => (int) $data['santri_id'], 'tanggal_lulus' => $data['tanggal_lulus'],
                ])),
        ];
    }
}
