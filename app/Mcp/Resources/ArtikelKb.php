<?php

namespace App\Mcp\Resources;

use App\Models\KbArtikel;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Contracts\HasUriTemplate;
use Laravel\Mcp\Support\UriTemplate;

final class ArtikelKb extends SumberAgent implements HasUriTemplate
{
    protected string $name = 'kb';

    protected string $title = 'Artikel Pusat Bantuan';

    protected string $description = 'Isi lengkap satu artikel Pusat Bantuan yang terbit (slug dari kb_cari).';

    public function uriTemplate(): UriTemplate
    {
        return new UriTemplate('pondok://kb/{slug}');
    }

    public function handle(Request $request): Response
    {
        $a = KbArtikel::query()->where('terbit', true)->where('slug', (string) $request->get('slug'))->first();

        return $a === null ? Response::error('Artikel tidak ditemukan.') : Response::text("# {$a->judul}\n\n".strip_tags($a->isi));
    }
}
