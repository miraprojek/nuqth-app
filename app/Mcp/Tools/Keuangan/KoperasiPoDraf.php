<?php

namespace App\Mcp\Tools\Keuangan;

use App\Actions\Koperasi\SimpanPo;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class KoperasiPoDraf extends AgentTool
{
    protected string $name = 'koperasi_po_draf';

    protected string $scope = 'koperasi:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Susun DRAF pesanan barang koperasi. Pengajuan, persetujuan, dan pengiriman ke vendor dilakukan manusia di panel.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'outlet_id' => $schema->integer()->required(),
            'vendor_id' => $schema->integer()->required(),
            'item' => $schema->array()->items($schema->object(['produk_id' => $schema->integer()->required(), 'qty' => $schema->integer()->min(1)->required(), 'harga' => $schema->integer()->min(1)->description('Harga beli per satuan, rupiah.')->required()]))->required(),
            'perkiraan_datang' => $schema->string()->format('date'),
            'catatan' => $schema->string()->max(255),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, SimpanPo::class, $this->ambil($request, ['outlet_id', 'vendor_id', 'item', 'perkiraan_datang', 'catatan']));
    }
}
