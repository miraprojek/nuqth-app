<?php

namespace App\Mcp\Tools\Keuangan;

use App\Enums\StatusTagihan;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use App\Models\Tagihan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TagihanRingkasan extends AgentTool
{
    protected string $name = 'tagihan_ringkasan';

    protected string $scope = 'keuangan:read';

    /** @var list<string> */
    protected array $izin = ['tagihan.view'];

    protected string $description = 'Ringkasan tagihan (rupiah bulat) per jenis: ditagih, potongan, terbayar, sisa. Saring per santri, kelas, unit, atau periode. Umur piutang ada di tagihan_tunggakan.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'santri_id' => $schema->integer(),
            'kelas_id' => $schema->integer(),
            'unit_id' => $schema->integer(),
            'periode' => $schema->string()->description('Mis. 2026-12.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $kelas = $request->get('kelas_id');
        $baris = Tagihan::query()->with('jenis')->where('status', '!=', StatusTagihan::Batal->value)
            ->when($request->get('santri_id'), fn ($q, $id) => $q->where('santri_id', (int) $id))
            ->when($kelas !== null, fn ($q) => $q->whereIn('santri_id', SantriTerjangkau::kueri($konteks)->anggotaRombel((int) $kelas)->select('santri.id')))
            ->when($request->get('unit_id'), fn ($q, $id) => $q->where('unit_id', (int) $id))
            ->when($request->get('periode'), fn ($q, $p) => $q->where('periode', (string) $p))
            ->groupBy('tagihan_jenis_id')->selectRaw('tagihan_jenis_id, count(*) as banyak, count(distinct santri_id) as orang, sum(jumlah) as ditagih, sum(diskon) as potongan, sum(terbayar) as bayar')->get()
            ->map(fn (Tagihan $t): array => ['jenis' => $t->jenis->nama, 'tagihan' => (int) $t->getAttribute('banyak'), 'santri' => (int) $t->getAttribute('orang'),
                'ditagih' => (int) $t->getAttribute('ditagih'), 'potongan' => (int) $t->getAttribute('potongan'), 'terbayar' => (int) $t->getAttribute('bayar'),
                'sisa' => (int) $t->getAttribute('ditagih') - (int) $t->getAttribute('potongan') - (int) $t->getAttribute('bayar')])->values();

        return HasilTool::ok(['total' => ['ditagih' => $baris->sum('ditagih'), 'potongan' => $baris->sum('potongan'), 'terbayar' => $baris->sum('terbayar'), 'sisa' => $baris->sum('sisa')], 'per_jenis' => $baris->all()]);
    }
}
