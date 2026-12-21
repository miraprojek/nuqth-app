<?php

namespace App\Http\Controllers;

use App\Models\SoalGambar;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Gambar soal CBT dari disk privat; hanya lewat URL bertanda tangan yang diterbitkan server. */
final class GambarSoal extends Controller
{
    public function __invoke(int $gambar): StreamedResponse
    {
        $g = SoalGambar::query()->findOrFail($gambar);
        abort_unless(Storage::disk(SoalGambar::DISK)->exists($g->path), 404);

        return Storage::disk(SoalGambar::DISK)->response($g->path, "soal-{$g->id}.webp", [
            'Content-Type' => $g->mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex',
        ]);
    }
}
