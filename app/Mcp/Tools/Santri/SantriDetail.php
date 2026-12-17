<?php

namespace App\Mcp\Tools\Santri;

use App\Agent\AuditLogger;
use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SantriDetail extends AgentTool
{
    protected string $name = 'santri_detail';

    protected string $scope = 'santri:read';

    /** @var list<string> */
    protected array $izin = ['santri.view', 'santri.view_kelas'];

    protected string $description = 'Data rinci satu santri + wali. NIK hanya 4 digit terakhir; HP/email wali dimasking kecuali token memiliki skop wali:read_contact (diaudit).';

    protected function parameter(JsonSchema $schema): array
    {
        return ['santri_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $s = SantriTerjangkau::temukan($konteks, (int) $request->get('santri_id'));
        $kontak = $konteks->punyaSkop('wali:read_contact') && $konteks->actor->can('wali.view');

        if ($kontak) {
            app(AuditLogger::class)->catatAkses('agent.kontak_wali', 'AI agent membaca kontak wali', $konteks->actor, ['santri_id' => $s->id]);
        }

        return HasilTool::ok(Format::santriRinci($s, $kontak), warnings: $kontak ? [] : ['Kontak wali dimasking (token tanpa skop wali:read_contact).']);
    }
}
