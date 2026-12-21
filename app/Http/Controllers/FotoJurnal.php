<?php

namespace App\Http\Controllers;

use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Models\JurnalMengajar;
use App\Support\Wajah\FotoBukti;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto jurnal mengajar berstempel: URL bertanda tangan berumur pendek, dan jurnalnya harus termasuk
 * yang boleh dilihat pengguna (guru hanya jurnalnya sendiri).
 */
final class FotoJurnal extends Controller
{
    public function __invoke(int $jurnal): StreamedResponse
    {
        abort_unless(auth()->user()?->can('jurnal.view') ?? false, 403);

        /** @var JurnalMengajar $baris */
        $baris = JurnalMengajarResource::getEloquentQuery()->findOrFail($jurnal);
        abort_if($baris->foto === null || ! Storage::disk(FotoBukti::DISK)->exists($baris->foto), 404);

        return Storage::disk(FotoBukti::DISK)->response($baris->foto, "jurnal-{$jurnal}.jpg", ['Cache-Control' => 'private, no-store']);
    }
}
