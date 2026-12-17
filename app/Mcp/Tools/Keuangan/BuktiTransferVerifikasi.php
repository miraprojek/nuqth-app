<?php

namespace App\Mcp\Tools\Keuangan;

use App\Actions\Keuangan\VerifikasiBuktiTransfer;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\BuktiTransfer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class BuktiTransferVerifikasi extends AgentTool
{
    protected string $name = 'bukti_transfer_verifikasi';

    protected string $scope = 'pembayaran:verify';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN verifikasi bukti transfer dengan usulan alokasi ke tagihan (rupiah bulat). Selalu R2 → Antrean Persetujuan; jurnal baru diposting setelah bendahara menyetujui.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'bukti_transfer_id' => $schema->integer()->required(),
            'alokasi' => $schema->array()->items($schema->object([
                'tagihan_id' => $schema->integer()->required(), 'jumlah' => $schema->integer()->min(0)->required(),
            ]))->description('Kosong = alokasi otomatis ke tagihan terlama.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $b = BuktiTransfer::query()->with('santri')->findOrFail((int) $request->get('bukti_transfer_id'));
        $konteks->ringkasan = 'Verifikasi bukti transfer Rp '.number_format($b->jumlah_transfer, 0, ',', '.')." dari wali {$b->santri->nama}";

        return $this->jalankan($request, VerifikasiBuktiTransfer::class, array_filter([
            'id' => $b->id,
            'alokasi' => is_array($request->get('alokasi')) ? array_map(fn (mixed $a): array => array_intersect_key((array) $a, array_flip(['tagihan_id', 'jumlah'])), $request->get('alokasi')) : null,
        ], fn (mixed $v): bool => $v !== null), Risk::R2);
    }
}
