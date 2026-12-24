<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Cms\SimpanBerita;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class CmsDrafBerita extends AgentTool
{
    protected string $name = 'cms_draf_berita';

    protected string $scope = 'cms:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Buat DRAF berita website. Foto dan penayangan dilakukan manusia di panel. Jangan menyebut data pribadi santri.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'judul' => $schema->string()->max(191)->required(),
            'ringkasan' => $schema->string()->max(300),
            'isi' => $schema->string()->max(60000)->required(),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, SimpanBerita::class, $this->ambil($request, ['judul', 'ringkasan', 'isi']));
    }
}
