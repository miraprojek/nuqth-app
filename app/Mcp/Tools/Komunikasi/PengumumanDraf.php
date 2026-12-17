<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class PengumumanDraf extends AgentTool
{
    protected string $name = 'pengumuman_draf';

    protected string $scope = 'pengumuman:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Buat/ubah DRAF pengumuman bertarget (belum terkirim ke siapa pun). Menerbitkan = pengumuman_terbitkan (R2). Dapat diurungkan 24 jam.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'pengumuman_id' => $schema->integer()->description('Isi untuk mengubah draf yang ada.'),
            'judul' => $schema->string()->max(150)->required(),
            'isi' => $schema->string()->max(5000)->required(),
            'target_peran' => $schema->array()->items($schema->string())->description('Kode peran, mis. ["ustadz","wali_kelas"].'),
            'target_wali' => $schema->boolean()->description('true = kirim ke wali santri.'),
            'target_kelas_ids' => $schema->array()->items($schema->integer()),
            'target_unit_ids' => $schema->array()->items($schema->integer()),
            'kanal' => $schema->array()->items($schema->string()->enum(['inapp', 'push', 'wa', 'email']))->description('Bawaan inapp.'),
            'tayang_mulai' => $schema->string()->format('date-time'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, SimpanPengumuman::class, array_filter([
            'pengumuman_id' => $request->get('pengumuman_id'),
            'judul' => $request->get('judul'), 'isi' => $request->get('isi'),
            'target' => ['peran' => (array) $request->get('target_peran', []), 'wali' => (bool) $request->get('target_wali', false),
                'kelas_ids' => (array) $request->get('target_kelas_ids', []), 'unit_ids' => (array) $request->get('target_unit_ids', [])],
            'kanal' => (array) ($request->get('kanal') ?: ['inapp']),
            'tayang_mulai' => $request->get('tayang_mulai'),
        ], fn (mixed $v): bool => $v !== null), format: fn ($h): array => ['id' => $h->data['id'] ?? null, 'status' => 'draf']);
    }
}
