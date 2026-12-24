<?php

namespace App\Mcp\Tools\Santri;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\SpmbPendaftar;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SpmbPendaftarDaftar extends AgentTool
{
    protected string $name = 'spmb_pendaftar_daftar';

    protected string $scope = 'spmb:read';

    /** @var list<string> */
    protected array $izin = ['spmb.view'];

    protected string $description = 'Daftar pendaftar SPMB (filter gelombang, status, kata kunci). HP wali dimasking.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'spmb_gelombang_id' => $schema->integer(),
            'status' => $schema->string()->enum(['baru', 'perbaikan', 'terverifikasi', 'diterima', 'cadangan', 'ditolak', 'menjadi_santri', 'batal']),
            'q' => $schema->string()->max(80),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $q = trim((string) $request->get('q', ''));
        $data = PendaftarTerjangkau::kueri($konteks)->with(['gelombang', 'jalur'])
            ->when($request->get('spmb_gelombang_id'), fn ($w, $id) => $w->where('spmb_gelombang_id', (int) $id))
            ->when($request->get('status'), fn ($w, $s) => $w->where('status', (string) $s))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%{$q}%")->orWhere('nomor', $q)))
            ->latest('id')->limit($this->batas($request))->get();

        return HasilTool::ok($data->map(fn (SpmbPendaftar $p): array => Format::pendaftar($p, false))->all());
    }
}
