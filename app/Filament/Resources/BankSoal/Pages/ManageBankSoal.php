<?php

namespace App\Filament\Resources\BankSoal\Pages;

use App\Actions\Cbt\SimpanBank;
use App\Filament\Resources\BankSoal\BankSoalResource;
use App\Filament\Support\Aksi;
use App\Models\BankSoal;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageBankSoal extends ManageRecords
{
    protected static string $resource = BankSoalResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Buat bank')->createAnother(false)->successNotification(null)
            ->using(fn (array $data) => Aksi::modal(app(SimpanBank::class), Aksi::polos($data))->subject)
            ->successRedirectUrl(fn (BankSoal $record): string => BankSoalResource::getUrl('kelola', ['record' => $record]))];
    }
}
