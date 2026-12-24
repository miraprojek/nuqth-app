<?php

namespace App\Mcp\Tools\Keuangan;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Produk;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class KoperasiStokMenipis extends AgentTool
{
    protected string $name = 'koperasi_stok_menipis';

    protected string $scope = 'koperasi:read';

    protected ?string $fitur = 'koperasi';

    /** @var list<string> */
    protected array $izin = ['koperasi.view'];

    protected string $description = 'Barang koperasi aktif yang stoknya sudah di batas minimum atau habis, paling kritis dulu.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['outlet_id' => $schema->integer(), 'limit' => $schema->integer()->min(1)->max(50)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $q = Produk::query()->where('is_aktif', true)->whereColumn('stok', '<=', 'stok_minimum')
            ->whereHas('outlet', fn ($w) => $w->where('tipe', 'barang')->when($request->get('outlet_id'), fn ($x, $id) => $x->whereKey((int) $id)));

        return HasilTool::ok(['jumlah' => (clone $q)->count(), 'barang' => $q->with('outlet')->orderByRaw('stok - stok_minimum')->orderBy('nama')->limit($this->batas($request, 25, 50))->get()
            ->map(fn (Produk $p): array => ['produk_id' => $p->id, 'nama' => $p->nama, 'outlet' => Format::rujukan($p->outlet), 'stok' => $p->stok, 'stok_minimum' => $p->stok_minimum, 'satuan' => $p->satuan])->all()],
            nextSteps: ['Susun pesanan dengan koperasi_po_draf.']);
    }
}
