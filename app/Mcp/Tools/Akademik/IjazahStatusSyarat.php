<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Enums\SyaratIjazah;
use App\Enums\TipeRombel;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use App\Models\IjazahPengajuan;
use App\Models\Unit;
use App\Queries\Ijazah\PeriksaClearance;
use App\Support\Akademik\AnggotaRombel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class IjazahStatusSyarat extends AgentTool
{
    private const KEUANGAN = [SyaratIjazah::Tunggakan->value, SyaratIjazah::Koperasi->value];

    protected string $name = 'ijazah_status_syarat';

    protected string $scope = 'ijazah:read';

    /** @var list<string> */
    protected array $izin = ['ijazah.view'];

    protected string $description = 'Syarat bebas tanggungan ijazah satu santri, dihitung langsung dari sumbernya. Tanpa santri_id: pengajuan ijazah terbaru. Rincian rupiah hanya bila token punya keuangan:read. Persetujuan dan penerbitan hanya oleh manusia.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['santri_id' => $schema->integer(), 'limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $pengajuan = IjazahPengajuan::query()->with(['santri', 'unit'])->latest('id');

        if ($request->get('santri_id') === null) {
            return HasilTool::ok($pengajuan->limit($this->batas($request))->get()->map(fn (IjazahPengajuan $p): array => ['santri' => Format::rujukan($p->santri), 'unit' => Format::rujukan($p->unit), 'status' => $p->status->value, 'diajukan_pada' => Format::waktu($p->diajukan_pada)])->all());
        }

        $santri = SantriTerjangkau::temukan($konteks, (int) $request->get('santri_id'));
        $p = $pengajuan->where('santri_id', $santri->id)->first();
        $unit = $p->unit ?? Unit::query()->findOrFail((AnggotaRombel::perTipe($santri)[TipeRombel::PondokTmi->value] ?? null)->unit_id ?? $santri->unit_id);
        $uang = $konteks->punyaSkop('keuangan:read') && $konteks->actor->can('tagihan.view');
        $syarat = [];

        foreach (app(PeriksaClearance::class)->untuk($santri, $unit, $p?->data_arab) as $kode => $h) {
            $tutup = ! $uang && in_array($kode, self::KEUANGAN, true);
            $syarat[] = ['syarat' => SyaratIjazah::from($kode)->getLabel(), 'terpenuhi' => $h['terpenuhi']] + ($h['terpenuhi'] || $tutup ? [] : ['rincian' => array_slice($h['rincian'], 0, 5)]);
        }

        return HasilTool::ok(['santri' => Format::rujukan($santri), 'unit' => Format::rujukan($unit), 'pengajuan' => $p?->status->value, 'lengkap' => array_filter($syarat, fn (array $s): bool => ! $s['terpenuhi']) === [], 'syarat' => $syarat],
            warnings: $uang ? [] : ['Rincian keuangan tidak ditampilkan karena skop token.']);
    }
}
