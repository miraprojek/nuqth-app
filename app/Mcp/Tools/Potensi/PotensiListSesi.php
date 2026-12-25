<?php

namespace App\Mcp\Tools\Potensi;

use App\Api\Format;
use App\Enums\StatusLembarPotensi;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\PotensiSesi;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class PotensiListSesi extends AgentTool
{
    protected string $name = 'potensi_list_sesi';

    protected string $scope = 'potensi:read';

    /** @var list<string> */
    protected array $izin = ['potensi.view'];

    protected string $description = 'SENSITIF (diaudit). Daftar sesi angket potensi dalam cakupan token: instrumen, periode, status, dan jumlah yang selesai.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['DRAFT', 'AKTIF', 'DITUTUP']),
            'kelas_id' => $schema->integer(),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $sesi = AksesPotensi::sesi($konteks->actor)->with(['instrumen', 'unit'])->withCount(['lembar as selesai_count' => fn ($q) => $q->withoutGlobalScope('unit')->where('status', StatusLembarPotensi::Selesai->value)])
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', (string) $s))->when($request->get('kelas_id'), fn ($q, $id) => $q->whereJsonContains('kelas_ids', (int) $id))
            ->latest('id')->limit($this->batas($request))->get();

        return HasilTool::ok($sesi->map(fn (PotensiSesi $s): array => ['id' => $s->id, 'nama' => $s->nama, 'unit' => Format::rujukan($s->unit), 'jenis' => $s->instrumen->jenis_analisis, 'instrumen' => $s->instrumen->nama,
            'semester' => $s->semester->value, 'responden' => $s->responden->value, 'mulai' => Format::waktu($s->mulai), 'selesai' => Format::waktu($s->selesai), 'status' => $s->status->value, 'lembar_selesai' => (int) $s->getAttribute('selesai_count')])->all());
    }
}
