<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Support\AksesUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;

final class BkRingkasanDisiplin extends AgentTool
{
    protected string $name = 'bk_ringkasan_disiplin';

    protected string $scope = 'bk:read';

    /** @var list<string> */
    protected array $izin = ['bk.view'];

    protected string $description = 'SENSITIF (diaudit). Ringkasan agregat pelanggaran N hari terakhir: jumlah per kategori dan santri dengan poin tertinggi. Tanpa uraian kasus.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'hari' => $schema->integer()->min(1)->max(90),
            'limit' => $schema->integer()->min(1)->max(20),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $dari = today()->subDays(max(1, min(90, (int) ($request->get('hari') ?? 30))) - 1);
        $unit = AksesUnit::ids($konteks->actor);
        $dasar = DB::table('pelanggaran as p')->whereNull('p.deleted_at')->where('p.status', 'tercatat')->where('p.waktu', '>=', $dari)
            ->when($unit !== null, fn ($q) => $q->whereIn('p.unit_id', $unit));

        $kategori = (clone $dasar)->join('pelanggaran_kategori as k', 'k.id', '=', 'p.pelanggaran_kategori_id')
            ->groupBy('k.nama')->selectRaw('k.nama as kategori, count(*) as jumlah, sum(p.poin) as poin')->orderByDesc('jumlah')->get();
        $teratas = (clone $dasar)->join('santri as s', 's.id', '=', 'p.santri_id')
            ->groupBy('s.id', 's.nama')->selectRaw('s.id as santri_id, s.nama, sum(p.poin) as poin, count(*) as jumlah')
            ->orderByDesc('poin')->limit($this->batas($request, 10, 20))->get();

        return HasilTool::ok(['sejak' => $dari->toDateString(), 'total' => (int) $kategori->sum('jumlah'),
            'per_kategori' => $kategori->map(fn ($r): array => (array) $r)->all(),
            'santri_poin_tertinggi' => $teratas->map(fn ($r): array => ['santri_id' => (int) $r->santri_id, 'nama' => $r->nama, 'poin' => (int) $r->poin, 'jumlah' => (int) $r->jumlah])->all()]);
    }
}
