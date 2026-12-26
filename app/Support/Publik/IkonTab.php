<?php

namespace App\Support\Publik;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;

/**
 * Ikon tab browser (D-253): logo pondok bila berkasnya ada di disk `public`, selain itu ikon NUQTH.
 * URL selalu relatif ke root supaya lolos CSP `img-src 'self'` di host mana pun.
 */
final class IkonTab
{
    public const BAWAAN = '/images/publik/ikon/ikon-192.png';

    private const MIME = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon',
    ];

    /** @return array{url: string, type: string|null, apple: string} */
    public static function data(): array
    {
        $bawaan = ['url' => self::BAWAAN, 'type' => 'image/png', 'apple' => self::BAWAAN];
        $logo = pengaturan('pondok.logo');

        if (! is_string($logo) || $logo === '' || str_contains($logo, '..') || preg_match('#^([/\\\\]|[a-z][a-z0-9+.-]*:)#i', $logo) === 1) {
            return $bawaan;
        }

        try {
            $disk = Storage::disk('public');

            if (! $disk->exists($logo)) {
                return $bawaan;
            }

            $url = AsetPublik::url($logo).'?v='.$disk->lastModified($logo);
        } catch (FilesystemException) {
            return $bawaan;
        }

        $type = self::MIME[strtolower(pathinfo($logo, PATHINFO_EXTENSION))] ?? null;

        // iOS tidak memakai SVG untuk ikon layar utama, dan dukungan WebP-nya tidak pasti.
        return ['url' => $url, 'type' => $type, 'apple' => in_array($type, ['image/png', 'image/jpeg'], true) ? $url : self::BAWAAN];
    }
}
