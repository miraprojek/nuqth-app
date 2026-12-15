<?php

namespace App\Filament\Resources\KalenderAkademik\Pages;

use App\Actions\Akademik\BuatAgendaKalender;
use App\Filament\Resources\KalenderAkademik\KalenderAkademikResource;
use App\Filament\Support\Aksi;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateAgenda extends CreateRecord
{
    protected static string $resource = KalenderAkademikResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Aksi::jalankan(app(BuatAgendaKalender::class), $data)->subject ?? throw new Halt;
    }
}
