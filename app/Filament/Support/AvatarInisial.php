<?php

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** Avatar inisial sebagai SVG `data:`; bawaan Filament memanggil ui-avatars.com dan mengirim inisial serta IP pengguna (D-239). */
final class AvatarInisial implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $inisial = str(Filament::getNameForDefaultAvatar($record))->squish()->explode(' ')
            ->map(fn (string $kata): string => mb_substr((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $kata), 0, 1))
            ->filter()->take(2)->implode('');

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#161A19"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" font-family="sans-serif" font-size="26" fill="#FFFFFF">'.e(mb_strtoupper($inisial)).'</text></svg>');
    }
}
