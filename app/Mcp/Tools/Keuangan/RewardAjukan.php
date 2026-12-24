<?php

namespace App\Mcp\Tools\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Reward\AjukanReward;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class RewardAjukan extends AgentTool
{
    protected string $name = 'reward_ajukan';

    protected string $scope = 'reward:request';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN reward pegawai (rupiah bulat). R2 → Antrean Persetujuan; sesudah itu reward tetap menunggu keputusan pimpinan sebelum menjadi beban.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'unit_id' => $schema->integer()->required(),
            'sumber' => $schema->string()->enum(['kinerja', 'shu'])->required(),
            'dasar' => $schema->string()->min(5)->max(255)->description('Dasar pemberian reward.')->required(),
            'item' => $schema->array()->items($schema->object(['pegawai_id' => $schema->integer()->required(), 'jumlah' => $schema->integer()->min(1)->required()]))->required(),
            'koperasi_shu_id' => $schema->integer()->description('Wajib bila sumber = shu.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $item = array_filter((array) $request->get('item'), is_array(...));
        $konteks->ringkasan = 'Ajukan reward '.Rupiah::format((int) array_sum(array_column($item, 'jumlah'))).' untuk '.count($item).' pegawai';

        return $this->jalankan($request, AjukanReward::class, [...$this->ambil($request, ['unit_id', 'sumber', 'item', 'koperasi_shu_id']), 'alasan' => $request->get('dasar')], Risk::R2);
    }
}
