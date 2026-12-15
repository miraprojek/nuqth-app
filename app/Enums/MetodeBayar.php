<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum MetodeBayar: string implements HasLabel
{
    case Tunai = 'tunai';
    case Transfer = 'transfer';
    case Gateway = 'gateway';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::Transfer => 'Transfer manual',
            self::Gateway => 'Pembayaran daring',
        };
    }
}
