<?php

namespace App\Mcp\Tools\Santri;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Santri;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SantriCari extends AgentTool
{
    protected string $name = 'santri_cari';

    protected string $scope = 'santri:read';

    /** @var list<string> */
    protected array $izin = ['santri.view', 'santri.view_kelas'];

    protected string $description = 'Cari santri berdasarkan nama/NIS/NISN, opsional filter kelas, unit, status. Hasil ringkas tanpa NIK atau kontak.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->max(80)->description('Nama, NIS, atau NISN.'),
            'kelas_id' => $schema->integer(),
            'unit_id' => $schema->integer(),
            'status' => $schema->string()->enum(['aktif', 'cuti', 'mutasi_keluar', 'lulus', 'keluar']),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $q = trim((string) $request->get('q', ''));

        $santri = SantriTerjangkau::kueri($konteks)->with(['unit', 'kelas'])
            ->when($request->get('kelas_id'), fn ($w, $id) => $w->where('kelas_id', (int) $id))
            ->when($request->get('unit_id'), fn ($w, $id) => $w->where('unit_id', (int) $id))
            ->when($request->get('status'), fn ($w, $s) => $w->where('status', (string) $s))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('nama', 'like', "%{$q}%")->orWhere('nis', $q)->orWhere('nisn', $q)))
            ->orderBy('nama')->limit($this->batas($request))->get();

        return HasilTool::ok($santri->map(fn (Santri $s): array => Format::santri($s))->all());
    }
}
