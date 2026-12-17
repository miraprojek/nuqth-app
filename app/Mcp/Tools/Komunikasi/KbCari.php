<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Integrations\Ai\AiGateway;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\KbArtikel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;

final class KbCari extends AgentTool
{
    protected string $name = 'kb_cari';

    protected string $scope = 'komunikasi:read';

    protected string $description = 'Cari artikel Pusat Bantuan (knowledge base) yang terbit; skor kecocokan 0–1 dan cuplikan. Isi lengkap: resource pondok://kb/{slug}.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->min(2)->max(200)->required(),
            'limit' => $schema->integer()->min(1)->max(10),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:200']]);
        $kata = AiGateway::kata((string) $request->get('q'));

        $hasil = KbArtikel::query()->where('terbit', true)->get(['id', 'judul', 'slug', 'kategori', 'isi', 'kata_kunci'])
            ->map(fn (KbArtikel $a): array => ['id' => $a->id, 'judul' => $a->judul, 'slug' => $a->slug, 'kategori' => $a->kategori,
                'skor' => round(AiGateway::skorKecocokan($kata, $a->judul.' '.$a->kata_kunci, $a->isi), 3), 'cuplikan' => Str::limit(strip_tags($a->isi), 240)])
            ->filter(fn (array $a): bool => $a['skor'] > 0)->sortByDesc('skor')->take($this->batas($request, 5, 10))->values()->all();

        return HasilTool::ok($hasil, warnings: $hasil === [] ? ['Tidak ada artikel yang cocok; jangan mengarang jawaban.'] : []);
    }
}
