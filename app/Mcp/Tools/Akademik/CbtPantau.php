<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Ujian;
use App\Queries\Cbt\DataMonitor;
use App\Support\Cbt\AksesPantau;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Hanya jumlah: tanpa soal, jawaban, kunci, token ujian, atau nama peserta. */
final class CbtPantau extends AgentTool
{
    protected string $name = 'cbt_pantau';

    protected string $scope = 'ujian:read';

    /** @var list<string> */
    protected array $izin = ['ujian.awasi', 'cbt.hapus_sesi'];

    protected string $description = 'Pantau CBT. Tanpa ujian_id: jadwal CBT hari ini. Dengan ujian_id: jumlah peserta per keadaan (belum, mengerjakan, dikunci, selesai, luring, melanggar). Tanpa soal, jawaban, atau token ujian.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['ujian_id' => $schema->integer()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $q = Ujian::query()->with('mapel')->whereNotNull('bank_soal_id');
        $info = fn (Ujian $u): array => ['id' => $u->id, 'judul' => $u->judul, 'mapel' => Format::rujukan($u->mapel), 'mulai' => Format::waktu($u->mulai), 'selesai' => Format::waktu($u->selesai), 'status' => $u->status->value];

        if ($request->get('ujian_id') === null) {
            return HasilTool::ok($q->whereDate('mulai', '<=', today())->whereDate('selesai', '>=', today())->orderBy('mulai')->limit(50)->get()
                ->filter(fn (Ujian $u): bool => AksesPantau::boleh($konteks->actor, $u))->take(25)->map($info)->values()->all());
        }

        $u = $q->findOrFail((int) $request->get('ujian_id'));
        $ruang = AksesPantau::ruang($konteks->actor, $u);

        if ($ruang === []) {
            throw new AuthorizationException;
        }

        return HasilTool::ok($info($u) + ['peserta' => app(DataMonitor::class)->ringkas($u, $ruang)]);
    }
}
