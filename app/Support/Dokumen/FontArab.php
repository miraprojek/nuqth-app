<?php

namespace App\Support\Dokumen;

/**
 * Font Arab untuk PDF dompdf (Tahap 12D-1, D-165). Traditional Arabic (trado.ttf/tradbd.ttf) berlisensi Microsoft sehingga tidak
 * dibundel: dicari di NUQTH_FONT_ARAB_DIR, lalu C:/Windows/Fonts, lalu storage/app/fonts; bila tidak ada → Amiri bawaan (OFL).
 * Lihat docs/FONT-PDF.md.
 */
final class FontArab
{
    private const REGULER = ['trado.ttf', 'TRADO.TTF'];

    private const TEBAL = ['tradbd.ttf', 'tradbdo.ttf', 'TRADBD.TTF', 'TRADBDO.TTF'];

    /** @var array{nama: string, regular: string, bold: string, tradisional: bool}|null */
    private static ?array $cache = null;

    /** @return array{nama: string, regular: string, bold: string, tradisional: bool} */
    public static function berkas(): array
    {
        return self::$cache ??= self::cari();
    }

    /** Hanya untuk tes: lupakan hasil pencarian sebelumnya. */
    public static function lupakan(): void
    {
        self::$cache = null;
    }

    /** @return array{nama: string, regular: string, bold: string, tradisional: bool} */
    private static function cari(): array
    {
        $folder = array_filter([config('nuqth.pdf.font_arab_dir'), 'C:/Windows/Fonts', storage_path('app/fonts')]);

        foreach ($folder as $dir) {
            $reguler = self::pertama((string) $dir, self::REGULER);

            if ($reguler !== null) {
                return [
                    'nama' => 'Traditional Arabic',
                    'regular' => $reguler,
                    'bold' => self::pertama((string) $dir, self::TEBAL) ?? $reguler,
                    'tradisional' => true,
                ];
            }
        }

        return [
            'nama' => 'Amiri',
            'regular' => self::jalur(resource_path('fonts/Amiri-Arabic-Regular.ttf')),
            'bold' => self::jalur(resource_path('fonts/Amiri-Arabic-Bold.ttf')),
            'tradisional' => false,
        ];
    }

    /** @param list<string> $nama */
    private static function pertama(string $dir, array $nama): ?string
    {
        foreach ($nama as $n) {
            $path = rtrim($dir, '/\\').'/'.$n;

            if (is_file($path) && is_readable($path)) {
                return self::jalur($path);
            }
        }

        return null;
    }

    private static function jalur(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
