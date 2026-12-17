<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Komunikasi\Pesan\KirimPesan;
use App\Actions\Komunikasi\Pesan\MulaiPercakapan;
use App\Agent\ActionRunner;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class PesanKirim extends AgentTool
{
    protected string $name = 'pesan_kirim';

    protected string $scope = 'pesan:send';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Kirim pesan pribadi ke satu pengguna atas nama penanggung jawab token. Ke sesama staf = R1 langsung; ke wali/santri = R2 (masuk Antrean Persetujuan). Maks 1 pesan R2 menunggu per jam.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->integer()->required(),
            'isi' => $schema->string()->max(2000)->required(),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $tujuan = User::query()->findOrFail((int) $request->get('user_id'));
        $keLuar = $tujuan->hasAnyRole(['wali', 'santri']);
        $risiko = $keLuar ? Risk::R2 : null;
        $konteks->ringkasan = "Kirim pesan ke {$tujuan->name}".($keLuar ? ' (wali/santri)' : '');

        if ((bool) $request->get('dry_run', false)) {
            return new HasilTool('ok', ['penerima' => $tujuan->name, 'risiko' => ($risiko ?? Risk::R1)->value, 'isi' => $request->get('isi')],
                pesan: 'Pratinjau pesan; tidak ada yang dikirim.', dryRun: true);
        }

        $thread = app(ActionRunner::class)->run(app(MulaiPercakapan::class), $konteks->actor, ['user_id' => $tujuan->id]);

        if ($thread->status !== ResultStatus::Ok) {
            return HasilTool::dariAction($thread);
        }

        return $this->jalankan($request, KirimPesan::class, ['pesan_thread_id' => $thread->data['id'], 'isi' => $request->get('isi')], $risiko);
    }
}
