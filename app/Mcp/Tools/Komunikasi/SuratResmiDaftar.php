<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\SuratKeluar;
use App\Models\Unit;
use App\Support\Surat\AksesSurat;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SuratResmiDaftar extends AgentTool
{
    protected string $name = 'surat_resmi_daftar';

    protected string $scope = 'surat_resmi:read';

    /** @var list<string> */
    protected array $izin = ['surat_resmi.view'];

    protected string $description = 'Daftar surat resmi (SK Pengurus, SPA, Surat Tugas, Surat Keterangan) dalam cakupan token: nomor, jenis, perihal, tanggal, status. Tanpa isi surat.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'jenis_surat' => $schema->string()->enum(['sk_pengurus', 'spa', 'tugas', 'keterangan']),
            'status' => $schema->string()->enum(['draf', 'diajukan', 'disahkan', 'dicabut', 'diganti']),
            'unit_id' => $schema->integer(),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $surat = AksesSurat::resmi($konteks->actor)->when($request->get('jenis_surat'), fn ($q, $j) => $q->where('jenis_surat', (string) $j))->when($request->get('status'), fn ($q, $s) => $q->where('status', (string) $s))
            ->when($request->get('unit_id'), fn ($q, $id) => $q->where('unit_id', (int) $id))->latest('id')->limit($this->batas($request))->get();
        $unit = Unit::query()->withoutGlobalScopes()->whereIn('id', $surat->pluck('unit_id')->filter())->pluck('nama', 'id');

        return HasilTool::ok($surat->map(fn (SuratKeluar $s): array => ['id' => $s->id, 'jenis' => $s->jenis_surat->value, 'penerbit' => $s->unit_id === null ? 'Pondok' : $unit[$s->unit_id], 'nomor' => $s->nomor, 'perihal' => $s->perihal,
            'tanggal' => $s->tanggal->toDateString(), 'status' => $s->status->value])->all());
    }
}
