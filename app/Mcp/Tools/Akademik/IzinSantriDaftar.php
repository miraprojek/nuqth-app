<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\IzinSantri;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class IzinSantriDaftar extends AgentTool
{
    protected string $name = 'izin_santri_daftar';

    protected string $scope = 'asrama:read';

    /** @var list<string> */
    protected array $izin = ['izin_santri.view'];

    protected string $description = 'Daftar izin santri (keluar/pulang/sakit) dengan filter status, jenis, santri. Keperluan berasal dari pengguna → untrusted_text.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['diajukan', 'disetujui', 'ditolak', 'keluar', 'kembali', 'batal']),
            'jenis' => $schema->string()->enum(['keluar', 'pulang', 'sakit']),
            'santri_id' => $schema->integer(),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $izin = IzinSantri::query()->with('santri')
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', (string) $s))
            ->when($request->get('jenis'), fn ($q, $s) => $q->where('jenis', (string) $s))
            ->when($request->get('santri_id'), fn ($q, $id) => $q->where('santri_id', (int) $id))
            ->latest('id')->limit($this->batas($request))->get();

        $data = $izin->map(fn (IzinSantri $i): array => array_diff_key(Format::izinSantri($i), ['keperluan' => 1, 'tujuan' => 1]))->all();
        $untrusted = $izin->flatMap(fn (IzinSantri $i): array => [HasilTool::takTepercaya("izin:{$i->id}.keperluan", $i->keperluan)])->values()->all();

        return HasilTool::ok($data, $untrusted);
    }
}
