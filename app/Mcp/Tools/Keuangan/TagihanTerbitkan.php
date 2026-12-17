<?php

namespace App\Mcp\Tools\Keuangan;

use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TagihanTerbitkan extends AgentTool
{
    protected string $name = 'tagihan_terbitkan';

    protected string $scope = 'tagihan:issue';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN penerbitan tagihan massal. Selalu R2 → Antrean Persetujuan Agent dengan pratinjau jumlah & total rupiah; tidak ada tagihan dibuat sebelum bendahara menyetujui.';

    /** @return array<string, mixed> */
    public static function skema(JsonSchema $schema): array
    {
        return [
            'unit_id' => $schema->integer()->required(),
            'tagihan_jenis_id' => $schema->integer()->required(),
            'periode' => $schema->string()->max(20)->required()->description('Mis. 2027-01.'),
            'nominal' => $schema->integer()->min(1)->description('Rupiah bulat; kosong = tarif jenis tagihan.'),
            'jatuh_tempo' => $schema->string()->format('date'),
            'kelas_ids' => $schema->array()->items($schema->integer()),
            'keterangan' => $schema->string()->max(200),
        ];
    }

    /** @return array<string, mixed> */
    public static function input(Request $request): array
    {
        return array_filter([
            'unit_id' => $request->get('unit_id'), 'tagihan_jenis_id' => $request->get('tagihan_jenis_id'), 'periode' => $request->get('periode'),
            'nominal' => $request->get('nominal'), 'jatuh_tempo' => $request->get('jatuh_tempo'), 'kelas_ids' => $request->get('kelas_ids'),
            'keterangan' => $request->get('keterangan'),
        ], fn (mixed $v): bool => $v !== null);
    }

    protected function parameter(JsonSchema $schema): array
    {
        return self::skema($schema);
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $konteks->ringkasan = 'Terbitkan tagihan massal periode '.$request->get('periode');

        return $this->jalankan($request, TerbitkanTagihanMassal::class, self::input($request), Risk::R2);
    }
}
