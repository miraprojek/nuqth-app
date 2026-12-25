<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Survei;
use App\Models\SurveiJawaban;
use App\Support\AksesUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SurveiHasil extends AgentTool
{
    private const JAWABAN_TEKS = 10;

    protected string $name = 'survei_hasil';

    protected string $scope = 'survei:read';

    /** @var list<string> */
    protected array $izin = ['survei.view'];

    protected string $description = 'Tanpa survei_id: daftar survei terbaru dan jumlah responnya. Dengan survei_id: rekap per pertanyaan tanpa identitas responden; jawaban bebas (maks. 10 per pertanyaan) = untrusted_text.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['survei_id' => $schema->integer(), 'limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $unit = AksesUnit::ids($konteks->actor);
        $q = Survei::query()->withCount('respon')->when($unit !== null, fn ($w) => $w->where(fn ($x) => $x->whereNull('unit_id')->orWhereIn('unit_id', (array) $unit)));
        $info = fn (Survei $s): array => ['id' => $s->id, 'judul' => $s->judul, 'status' => $s->status->value, 'anonim' => $s->anonim, 'respon' => (int) $s->getAttribute('respon_count')];

        if ($request->get('survei_id') === null) {
            return HasilTool::ok($q->latest('id')->limit($this->batas($request))->get()->map($info)->all());
        }

        $s = $q->with('pertanyaan')->findOrFail((int) $request->get('survei_id'));
        $jawaban = SurveiJawaban::query()->whereIn('survei_respon_id', $s->respon()->select('id'))->get()->groupBy('survei_pertanyaan_id');
        $rekap = [];
        $teks = [];

        foreach ($s->pertanyaan->sortBy('urutan') as $p) {
            $nilai = ($jawaban[$p->id] ?? collect())->pluck('nilai');
            $baris = ['pertanyaan' => $p->teks, 'jenis' => $p->jenis, 'dijawab' => $nilai->count()];

            if (in_array($p->jenis, ['pilihan', 'ganda'], true)) {
                $hitung = $nilai->flatMap(fn (string $v): array => $p->jenis === 'ganda' ? (array) json_decode($v, true) : [$v])->countBy();
                $baris['pilihan'] = array_map(fn (string $o): array => ['opsi' => $o, 'jumlah' => (int) ($hitung[$o] ?? 0)], $p->opsi ?? []);
            } elseif ($p->jenis === 'skala') {
                $baris['rata_rata'] = $nilai->isEmpty() ? null : round((float) $nilai->avg(), 2);
            } else {
                array_push($teks, ...$nilai->take(self::JAWABAN_TEKS)->map(fn (string $v): array => HasilTool::takTepercaya("pertanyaan:{$p->id}.jawaban", $v))->all());
            }

            $rekap[] = $baris;
        }

        return HasilTool::ok($info($s) + ['pertanyaan' => $rekap], $teks);
    }
}
