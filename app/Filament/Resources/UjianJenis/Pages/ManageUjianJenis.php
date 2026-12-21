<?php

namespace App\Filament\Resources\UjianJenis\Pages;

use App\Actions\Ujian\SimpanJenisUjian;
use App\Filament\Resources\UjianJenis\UjianJenisResource;
use App\Filament\Support\Aksi;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUjianJenis extends ManageRecords
{
    protected static string $resource = UjianJenisResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah jenis')->successNotification(null)
            ->using(fn (array $data) => Aksi::modal(app(SimpanJenisUjian::class), Aksi::polos($data))->subject)];
    }
}
