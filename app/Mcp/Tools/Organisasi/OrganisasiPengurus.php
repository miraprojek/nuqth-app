<?php

namespace App\Mcp\Tools\Organisasi;

use App\Enums\StatusMasaKhidmat;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\MasaKhidmat;
use App\Queries\Organisasi\SusunanPengurus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class OrganisasiPengurus extends AgentTool
{
    protected string $name = 'organisasi_pengurus';

    protected string $scope = 'organisasi:read';

    /** @var list<string> */
    protected array $izin = ['organisasi.view'];

    protected string $description = 'Susunan pengurus masa khidmat aktif, termasuk posisi kosong dan rangkap jabatan. Tanpa unit_id = pengurus Pondok.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['unit_id' => $schema->integer(), 'hanya_kosong' => $schema->boolean(), 'limit' => $schema->integer()->min(1)->max(100)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $unit = $request->get('unit_id');
        $masa = MasaKhidmat::query()->where('unit_id', $unit === null ? null : (int) $unit)->where('status', StatusMasaKhidmat::Aktif->value)->first();

        if ($masa === null) {
            return HasilTool::ok(['posisi' => 0, 'kosong' => 0, 'pengurus' => []], warnings: ['Belum ada masa khidmat aktif di cakupan token.']);
        }

        $semua = app(SusunanPengurus::class)->untuk($masa);
        $baris = $request->get('hanya_kosong') ? $semua->where('kosong', true) : $semua;

        return HasilTool::ok(['penerbit' => $masa->penerbit(), 'masa_khidmat' => $masa->nama, 'posisi' => $semua->count(), 'kosong' => $semua->where('kosong', true)->count(),
            'pengurus' => $baris->take($this->batas($request, 50, 100))->map(fn (array $b): array => array_intersect_key($b, array_flip(['divisi', 'jabatan', 'nama', 'keterangan', 'kosong'])))->values()->all()]);
    }
}
