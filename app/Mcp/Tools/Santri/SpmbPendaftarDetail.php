<?php

namespace App\Mcp\Tools\Santri;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SpmbPendaftarDetail extends AgentTool
{
    protected string $name = 'spmb_pendaftar_detail';

    protected string $scope = 'spmb:read';

    /** @var list<string> */
    protected array $izin = ['spmb.view'];

    protected string $description = 'Rincian satu pendaftar SPMB: jalur, status, asal sekolah, nilai akhir, dan peringkat. HP wali dimasking; NIK tidak dikirim. Catatan = untrusted_text.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['spmb_pendaftar_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $p = PendaftarTerjangkau::kueri($konteks)->with(['gelombang', 'jalur', 'unit'])->findOrFail((int) $request->get('spmb_pendaftar_id'));

        return HasilTool::ok(
            Format::pendaftar($p, false) + ['unit' => Format::rujukan($p->unit), 'tempat_lahir' => $p->tempat_lahir, 'tipe_asrama' => $p->tipe_asrama, 'wali_hubungan' => $p->wali_hubungan],
            array_values(array_map(fn (string $k): array => HasilTool::takTepercaya("pendaftar:{$p->id}.{$k}", $p->getAttribute($k)),
                array_filter(['catatan_pendaftar', 'catatan_panitia'], fn (string $k): bool => filled($p->getAttribute($k))))),
            nextSteps: ['Periksa berkasnya dengan spmb_cek_kelengkapan.'],
        );
    }
}
