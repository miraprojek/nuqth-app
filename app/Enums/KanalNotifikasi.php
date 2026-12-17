<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Kanal pengiriman notifikasi (SPEC §10.1). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum KanalNotifikasi: string implements HasColor, HasIcon, HasLabel
{
    case InApp = 'inapp';
    case WhatsApp = 'wa';
    case Push = 'push';
    case Email = 'email';

    /** Diambil integrasi (n8n) lewat polling REST API `/api/v1/notifikasi/ambil` (D-122), bukan dikirim server. */
    case Api = 'api';

    public function getLabel(): string
    {
        return match ($this) {
            self::InApp => 'Dalam aplikasi (lonceng)',
            self::WhatsApp => 'WhatsApp',
            self::Push => 'Web Push',
            self::Email => 'Email',
            self::Api => 'Integrasi API (n8n)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::InApp => 'primary',
            self::WhatsApp => 'success',
            self::Push => 'info',
            self::Email => 'gray',
            self::Api => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::InApp => Heroicon::OutlinedBell,
            self::WhatsApp => Heroicon::OutlinedChatBubbleLeftRight,
            self::Push => Heroicon::OutlinedDevicePhoneMobile,
            self::Email => Heroicon::OutlinedEnvelope,
            self::Api => Heroicon::OutlinedArrowsRightLeft,
        };
    }
}
